<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TheliaCMS\Page\Admin;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Content\Editing\PublishedRendering;
use OpenStudio\CmsBundle\Content\Editing\StaleDraftException;
use OpenStudio\CmsBundle\Content\Pipeline\PageContentNormalizer;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Admin\AccessibilityException;
use OpenStudio\CmsBundle\Page\Admin\DraftRendering;
use OpenStudio\CmsBundle\Page\Admin\EmptyPageContentException;
use OpenStudio\CmsBundle\Page\Admin\HeadingStructureException;
use OpenStudio\CmsBundle\Page\Admin\MissingPageFieldsException;
use OpenStudio\CmsBundle\Page\Admin\ModelPagePublicationException;
use OpenStudio\CmsBundle\Page\Admin\ModelPageSettingException;
use OpenStudio\CmsBundle\Page\Admin\PlaceholderPageContentException;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\PagePlace;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSettings;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Storage\Transactions;
use Propel\Runtime\Propel;
use Thelia\Domain\Ai\AiProvenance;
use TheliaCMS\Catalogue\Admin\ContentTargets;
use TheliaCMS\Content\Document;
use TheliaCMS\Content\DocumentRenderer;
use TheliaCMS\Content\DocumentValidator;
use TheliaCMS\Content\Editing\ContentWriter;
use TheliaCMS\Content\Editing\DraftLock;
use TheliaCMS\Content\Editing\TranslationFreshness;
use TheliaCMS\Content\InvalidDocumentException;
use TheliaCMS\Content\Pipeline\PublishedContentSanitizer;
use TheliaCMS\Generation\HeaderOutcome;
use TheliaCMS\Generation\PageHeader;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContent;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Model\Map\CmsPageContentTableMap;
use TheliaCMS\Model\Map\CmsPageI18nTableMap;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Page\CmsUrlService;
use TheliaCMS\Page\Document\PageDocumentWriter;
use TheliaCMS\Page\Field\PageFields;
use TheliaCMS\Page\PageAuthorship;
use TheliaCMS\Page\PageInvalidator;
use TheliaCMS\Page\PageTypeRepository;

/**
 * Every write to a page goes through here, so the side effects that must travel
 * with a change — rewritten URLs, revision snapshots, search payload — cannot
 * be forgotten by a caller.
 *
 * The rows of `cms_page` and `cms_page_i18n` are written through PageRows,
 * inside one unit of work (Storage\Transactions), and the cache purge and the
 * activity log run once it has committed. The `CmsPage` a caller hands in is
 * the carrier of what a screen set (and of the page it holds), never saved
 * here: its values go to the port as objects. The content row stays on its
 * model until lot J2b (`contentFor()`, `renderDraftAgain()`,
 * `removeProvenance()`, the contents of a copy, `publishedLocalesOf()`).
 */
final readonly class CmsPageWriter
{
    public function __construct(
        private Languages $languages,
        private CmsSettings $settings,
        private CmsUrlService $urls,
        private PageAuthorship $authorship,
        private CmsActivityLog $activityLog,
        private PageContentNormalizer $normalizer,
        private PublishedContentSanitizer $sanitizer,
        private DocumentValidator $validator,
        private DocumentRenderer $renderer,
        // Menus, lists of pages and a shared cache in front of the site hold
        // what this writer changes, and none of them can know on its own.
        private PageInvalidator $invalidator,
        private PageFields $fields,
        private PageTypeRepository $types,
        private PageDocumentWriter $documents,
        private ContentWriter $content,
        private ContentTargets $targets,
        private PageHeaderTranslator $headers,
        private TranslationFreshness $freshness,
        private PageAddresses $addresses,
        private PageRows $pages,
        private Transactions $transactions,
    ) {
    }

    public function saveDraft(CmsPage $page, string $locale, PageDraft $draft): void
    {
        $this->transactions->run(function () use ($page, $locale, $draft): void {
            $wasNew = $page->isNew();
            // Read before anything is written: it is what says whether this save
            // moved the page, and therefore whether the pages under it have to
            // follow.
            $formerAddress = $wasNew ? null : $this->addresses->current((int) $page->getId(), $locale);

            // The summary and the description are HTML a theme prints as it
            // is: they go through the filter the page content goes through.
            $mayPublishCustomCode = $this->mayPublishCustomCode();
            $page->setLocale($locale)
                ->setTitle($draft->title)
                ->setChapo($this->sanitizer->html($page->getChapo(), $mayPublishCustomCode))
                ->setDescription($this->sanitizer->html($page->getDescription(), $mayPublishCustomCode));
            // Read before the write clears it: whether the menus and the
            // breadcrumbs that name this page have to follow.
            $presenceChanged = $this->presenceChanges($page);
            $this->assertSoleModel($page);
            // Written on every save, values or not: a page whose type changed
            // drops here the values the new type does not define.
            $this->fields->write($page, $locale, $draft->fields ?? []);

            $author = $this->authorship->author();

            if ($wasNew) {
                $page->setId($this->pages->create($this->newPageOf($page, $author)));
            } else {
                $this->pages->saveSettings((int) $page->getId(), $this->settingsOf($page, $author));
            }

            $this->pages->writeTexts((int) $page->getId(), $this->textsOf($page, $locale), $author);
            $this->followWrite($page, $locale);

            // The content itself belongs to the builder screen. The row is
            // still created here: it is what tells the module which locales a
            // page exists in, when URLs are regenerated.
            $content = $this->contentFor($page, $locale);

            if ($content->isNew()) {
                $content->save(Propel::getConnection('TheliaMain'));
            }

            $address = $this->urls->refresh($page, $locale, $draft->slug);

            // The page changed parent, or was renamed: either way the addresses
            // of the pages under it were built from the one it no longer has, and
            // so were its own addresses in the other languages. Done inside the
            // transaction of the save, because a subtree half re-addressed is a
            // site where some pages answer and others do not.
            if (null !== $formerAddress && $formerAddress !== $address) {
                $this->urls->rebuildSubtree($page);
            } elseif (null === $formerAddress && !$wasNew) {
                // A first address in this locale: the pages under it translated
                // before it answer at the root of that language until then.
                $this->urls->rebuildDescendants($page, $locale);
            }

            $id = (int) $page->getId();
            $moved = !$wasNew && $formerAddress !== $address ? $this->branchIdsOf($id) : [];

            // The settings of a page are live as soon as they are saved — its
            // type picks the template it is served with, its SEO fields are in
            // its head — so the copy a shared cache holds is stale already. A
            // new page was served nowhere yet.
            $this->transactions->afterCommit(function () use ($wasNew, $moved, $presenceChanged, $id, $draft, $locale): void {
                if ($wasNew) {
                    // Nothing to drop.
                } elseif ([] !== $moved) {
                    // The pages under it moved with it.
                    $this->invalidator->presenceChanged(...$moved);
                } elseif ($presenceChanged) {
                    $this->invalidator->presenceChanged($id);
                } else {
                    $this->invalidator->contentChanged($id);
                }

                $this->activityLog->record($wasNew ? 'CREATE' : 'UPDATE', $id, \sprintf('CMS page "%s" saved in %s', $draft->title, $locale));
            });
        });
    }

    /**
     * Stores the document and its rendering, without touching the published
     * snapshot: saving never changes what visitors see.
     *
     * A generation hands in its provenance, which replaces the mark of the
     * draft. A person editing the draft hands in none, and the mark stays:
     * a section rewritten by hand is still part of a page the model wrote,
     * and nothing here can tell when that stops being true.
     *
     * @throws InvalidDocumentException when the document cannot be stored
     */
    public function saveContent(CmsPage $page, string $locale, Document $document, ?AiProvenance $provenance = null, ?int $readVersion = null): void
    {
        $this->content->saveContent($this->targets->forPage($page, $locale), $document, $provenance, $readVersion);
    }

    /**
     * Writes the title and the description search engines show, as the
     * generator proposed them, in the language given: only where the page
     * holds none yet, so what an editor wrote is never replaced. Like the
     * other settings of a page, they are live as soon as they are saved.
     *
     * @param array<string, string> $proposed `meta_title` and `meta_description`
     *
     * @return list<string> the columns written
     */
    public function saveSeo(CmsPage $page, string $locale, array $proposed): array
    {
        $page->setLocale($locale);
        $written = [];

        if ('' === trim((string) $page->getMetaTitle()) && '' !== ($proposed['meta_title'] ?? '')) {
            $page->setMetaTitle($proposed['meta_title']);
            $written[] = 'meta_title';
        }

        if ('' === trim((string) $page->getMetaDescription()) && '' !== ($proposed['meta_description'] ?? '')) {
            $page->setMetaDescription($proposed['meta_description']);
            $written[] = 'meta_description';
        }

        if ([] === $written) {
            return [];
        }

        $this->transactions->run(function () use ($page, $locale, $written): void {
            $this->pages->writeTexts((int) $page->getId(), $this->textsOf($page, $locale), $this->authorship->author());
            $this->followWrite($page, $locale);

            $this->transactions->afterCommit(function () use ($page, $locale, $written): void {
                $this->invalidator->contentChanged((int) $page->getId());
                $this->activityLog->record('UPDATE', (int) $page->getId(), \sprintf('CMS page #%d %s written in %s', $page->getId(), implode(' and ', $written), $locale));
            });
        });

        return $written;
    }

    /**
     * Writes the header a translation proposed (title, summary, description,
     * the two sharing texts) in the language given, where the page holds
     * nothing yet, and gives the language an address from the title when it
     * has none: what an editor wrote, and an address a page is online at, are
     * never replaced.
     */
    public function saveTranslatedHeader(CmsPage $page, string $locale, PageHeader $proposed): HeaderOutcome
    {
        return $this->headers->write($page, $locale, $proposed);
    }

    /**
     * Keeps the draft as it is before a generation replaces it, which
     * `restoreDraft()` puts back.
     */
    public function keepDraft(CmsPage $page, string $locale): void
    {
        $this->content->keepDraft($this->targets->forPage($page, $locale));
    }

    /**
     * The drafts kept for this page in this language, the latest first.
     *
     * @return list<array{id: int, date: \DateTimeInterface|null, sections: int}>
     */
    public function previousDrafts(CmsPage $page, string $locale): array
    {
        return $this->content->previousDrafts($this->targets->forPage($page, $locale));
    }

    /**
     * Puts a kept draft back as the draft, the current one kept in its
     * place: a restore is undone the same way.
     *
     * @throws \InvalidArgumentException when the revision is not a kept draft of this page in this language
     * @throws InvalidDocumentException  when the kept document no longer passes
     */
    public function restoreDraft(CmsPage $page, string $locale, int $revisionId, ?int $readVersion = null): void
    {
        $this->content->restoreDraft($this->targets->forPage($page, $locale), $revisionId, $readVersion);
    }

    /**
     * Sets the values of the fields of a page in this language, the others
     * kept: what the generator wrote along with the document. Like the other
     * settings of a page, they are live as soon as they are saved.
     *
     * @param array<string, mixed> $values
     *
     * @throws \TheliaCMS\Page\Field\InvalidFieldsException when a value is not one its field takes
     */
    public function saveFields(CmsPage $page, string $locale, array $values): void
    {
        $this->transactions->run(function () use ($page, $locale, $values): void {
            $this->fields->write($page, $locale, $values);

            // The values of the language go with its texts (`translated_fields`), the values shared by the languages are the page's.
            $this->pages->writeFields((int) $page->getId(), $page->getFields(), $this->authorship->author());
            $this->pages->writeTexts((int) $page->getId(), $this->textsOf($page, $locale), $this->authorship->author());
            $this->followWrite($page, $locale);

            $this->transactions->afterCommit(function () use ($page, $locale): void {
                $this->invalidator->contentChanged((int) $page->getId());
                $this->activityLog->record('UPDATE', (int) $page->getId(), \sprintf('CMS page #%d fields written in %s', $page->getId(), $locale));
            });
        });
    }

    /**
     * Renders the draft again from its document, for a rendering the module
     * or the theme changed since it was saved: the document, its author and
     * what is online stay as they are.
     *
     * The right to custom code is the one of whoever runs this, nobody from
     * the command line: a rendering that would take out an iframe the stored
     * one holds is not written, and the page waits for a save by someone who
     * holds the right.
     *
     * @throws InvalidDocumentException when the document is no longer accepted by the catalogue
     */
    public function renderDraftAgain(CmsPage $page, string $locale): DraftRendering
    {
        $content = $this->contentFor($page, $locale);
        $document = Document::fromJson($content->getDraftDocument());

        if (null === $document) {
            return DraftRendering::NoDraft;
        }

        $stored = $content->getDraftHtml();
        $html = $this->sanitizer->html($this->normalizer->html($this->renderer->render($this->validator->validate($document), $locale)), $this->mayPublishCustomCode());

        if ($html === $stored) {
            return DraftRendering::Unchanged;
        }

        if ($this->sanitizer->customCodeCount($html) < $this->sanitizer->customCodeCount($stored)) {
            return DraftRendering::KeptForCustomCode;
        }

        // Written on the version the document was read at, without moving it:
        // the document is the same. A save in between wrote the rendering of
        // its own document, which this one must not replace.
        $connection = Propel::getConnection('TheliaMain');
        $connection->beginTransaction();

        try {
            DraftLock::claim($connection, CmsPageContentTableMap::TABLE_NAME, (int) $content->getId(), (int) $content->getDraftVersion());
            $content->setDraftHtml($html)->save($connection);
            $connection->commit();
        } catch (StaleDraftException) {
            $connection->rollBack();

            return DraftRendering::ChangedMeanwhile;
        } catch (\Throwable $throwable) {
            $connection->rollBack();

            throw $throwable;
        }

        return DraftRendering::Rendered;
    }

    /**
     * Renders what is online again from the published document, for a
     * rendering the module changed since the page was published (the `sizes`
     * of its images, say). Only the published HTML is written: the draft, the
     * kept versions, the date of the publication, the search entry and the
     * activity log stay as they are, and none of the publication checks runs,
     * a page online being online whatever those would say today.
     *
     * Like `renderDraftAgain()`, it holds nobody's right to custom code.
     *
     * @param bool $write false for a dry run: the outcome is the same, nothing is written
     *
     * @throws InvalidDocumentException  when the document is no longer accepted by the catalogue
     * @throws EmptyPageContentException when the new rendering would show nothing
     */
    public function renderPublishedAgain(CmsPage $page, string $locale, bool $write = true): PublishedRendering
    {
        return $this->content->renderPublishedAgain($this->targets->forPage($page, $locale), $write);
    }

    /**
     * Promotes the draft to the published snapshot and takes a revision, in one
     * transaction: a half-published page would be served to visitors.
     *
     * @return list<string> what the author should fix in what went online (the headings, in `warn` mode): empty when nothing
     *
     * @throws EmptyPageContentException       when the draft would put nothing online
     * @throws PlaceholderPageContentException when the draft is still the sample text of a seeded page
     * @throws HeadingStructureException       when the headings are broken and the site keeps such a page offline
     * @throws AccessibilityException          when an image has no description or a link says nothing, and the site keeps such a page offline
     * @throws ModelPagePublicationException   when the page is the model of its type
     * @throws MissingPageFieldsException      when a field the type requires is empty
     * @throws InvalidDocumentException        when the draft is not a document the catalogue accepts
     */
    public function publish(CmsPage $page, string $locale, ?int $readVersion = null): array
    {
        return $this->content->publish($this->targets->forPage($page, $locale), $readVersion);
    }

    /**
     * Says whether this draft could go online, without writing anything.
     *
     * Runs the checks through the same pipeline `publish()` uses, so that a
     * caller able to publish in bulk can report what will be refused instead of
     * announcing a count it will not reach.
     *
     * @return list<string> the warnings `publish()` would return
     *
     * @throws EmptyPageContentException       when the draft would put nothing online
     * @throws PlaceholderPageContentException when the draft is still the sample text of a seeded page
     * @throws HeadingStructureException       when the headings are broken and the site keeps such a page offline
     * @throws ModelPagePublicationException   when the page is the model of its type
     * @throws MissingPageFieldsException      when a field the type requires is empty
     * @throws InvalidDocumentException        when the draft is not a document the catalogue accepts
     */
    public function assertPublishable(CmsPage $page, string $locale): array
    {
        return $this->content->assertPublishable($this->targets->forPage($page, $locale));
    }

    public function unpublish(CmsPage $page, string $locale): void
    {
        $this->content->unpublish($this->targets->forPage($page, $locale));
    }

    /**
     * Takes the mark of a generated content off the page in one language, for
     * the draft and for what is online: the editor states that a person
     * reviewed the text and answers for it. The previous drafts keep theirs,
     * so putting one back brings its mark back.
     *
     * The editor answers for the draft they read: one that moved since (a
     * generation finished in between, say) keeps its mark.
     *
     * @param int|null $readVersion the version of the draft the editor read
     *
     * @return bool false when the page carried no mark in this language
     *
     * @throws StaleDraftException when the draft moved since the version read
     */
    public function removeProvenance(CmsPage $page, string $locale, ?int $readVersion = null): bool
    {
        $content = CmsPageContentQuery::create()
            ->filterByPageId($page->getId())
            ->filterByLocale($locale)
            ->findOne();

        if (null === $content || (null === $content->getDraftProvenance() && null === $content->getPublishedProvenance())) {
            return false;
        }

        $wasOnline = null !== $content->getPublishedProvenance();

        $connection = Propel::getConnection('TheliaMain');
        $connection->beginTransaction();

        try {
            DraftLock::claim($connection, CmsPageContentTableMap::TABLE_NAME, (int) $content->getId(), $readVersion);
            $content->setDraftProvenance(null)
                ->setPublishedProvenance(null)
                ->save($connection);
            $connection->commit();
        } catch (\Throwable $throwable) {
            $connection->rollBack();

            throw $throwable;
        }
        $this->authorship->sign([(int) $page->getId()]);

        if ($wasOnline) {
            $this->invalidator->contentChanged((int) $page->getId());
        }

        $this->activityLog->record('UPDATE', (int) $page->getId(), \sprintf('CMS page #%d: AI mark removed in %s', $page->getId(), $locale));

        return true;
    }

    /**
     * Soft delete, cascading down the subtree.
     *
     * The cascade is done here rather than by a database constraint: a real
     * `ON DELETE CASCADE` on the parent would hard-delete the children behind
     * the bin. Leaving descendants alone is not an option either — they would
     * vanish from the tree (their parent is gone from it) while still being
     * served on the front.
     *
     * Rewritten URLs go immediately: kept, they would route visitors to a page
     * that no longer resolves, which is a 500 and not a 404. So do the rows of
     * `rewriting_url` that redirect to them, whatever their view (the former
     * address of a content a page took over): they would lead nowhere, and the
     * foreign key of `redirected` would refuse the delete. The activity log
     * counts those of another view.
     *
     * @return list<int> the pages actually binned, deepest first
     *
     * @throws ModelPageSettingException when the page is the model of its type or a content of a kind
     */
    public function moveToTrash(CmsPage $page): array
    {
        // The model of a type goes with its type, a content of a kind is not a page to remove.
        if (0 !== $page->getModel()) {
            throw ModelPageSettingException::trash((int) $page->getId());
        }

        return $this->transactions->run(function () use ($page): array {
            $ids = $this->branchIdsOf((int) $page->getId());
            $this->pages->moveToBin($ids, $this->authorship->author());
            // In the unit of the bin: a page that leaves the tree and keeps its addresses would route visitors to nothing.
            $removed = $this->addresses->removeOfPages($ids);

            $this->transactions->afterCommit(function () use ($ids, $page, $removed): void {
                $this->invalidator->presenceChanged(...$ids);
                $this->activityLog->record('DELETE', (int) $page->getId(), \sprintf('CMS pages moved to the bin: %s%s', implode(', ', $ids), $removed->logNote()));
            });

            return $ids;
        });
    }

    /**
     * Restores a page and everything binned underneath it. A descendant whose
     * own parent is still in the bin stays there: restoring it would put it
     * back in the tree under a page nobody can see.
     */
    public function restore(CmsPage $page, string $locale): void
    {
        if (!$this->isRestorable($page)) {
            throw new \DomainException('Restore the parent page first: this page would come back under a page that is still in the bin.');
        }

        $this->transactions->run(function () use ($page, $locale): void {
            $restored = $this->branchIdsOf((int) $page->getId(), includeDeleted: true);
            $this->pages->restore($restored, $this->authorship->author());

            foreach ($restored as $nodeId) {
                // Put back on the address it had, not on one derived from its
                // title: a page comes out of the bin the way it went in, edited
                // slug included.
                foreach ($this->localesOfContents($nodeId) as $contentLocale) {
                    $this->urls->rebuildStored($nodeId, $contentLocale);
                }

                $this->urls->rebuildStored($nodeId, $locale);
            }

            $this->transactions->afterCommit(function () use ($page, $restored): void {
                $this->invalidator->presenceChanged(...$restored);
                $this->activityLog->record('RESTORE', (int) $page->getId(), \sprintf('CMS page #%d restored from the bin', $page->getId()));
            });
        });
    }

    /**
     * Copies a page and its content in every locale, as a draft.
     *
     * The copy is deliberately never published and never inherits the
     * publication window: duplicating a live page must not put a second live
     * page online behind the editor's back.
     */
    public function duplicate(CmsPage $page, string $locale, string $titleSuffix): CmsPage
    {
        $copy = $this->copyOf($page, ' '.$titleSuffix, visible: false);

        $this->activityLog->record('CREATE', (int) $copy->getId(), \sprintf('CMS page #%d duplicated from #%d', $copy->getId(), $page->getId()));

        return $copy;
    }

    /**
     * The model of a page type: a page of that type nobody publishes, holding
     * the demo content its pages start from. Kept at the root of the tree,
     * offline, out of the page list.
     *
     * @throws \LogicException when the type has a model already
     */
    public function createModel(string $pageType, string $locale, string $title): CmsPage
    {
        if (null !== $this->types->modelOf($pageType)) {
            throw new \LogicException(\sprintf('The page type "%s" has a model already.', $pageType));
        }

        $model = new CmsPage();
        $model->setParent(0)
            ->setPosition(0)
            ->setVisible(0)
            ->setPageType($pageType)
            ->setModel(1);

        $this->saveDraft($model, $locale, new PageDraft(title: $title));

        return $model;
    }

    /**
     * A new page of the type of this model: its content in every language,
     * its fields, its settings, as a draft at the root of the tree, named
     * in this language as the editor asked. Online once published, like any
     * page created in the back office.
     *
     * @throws \LogicException when the page is not a model
     */
    public function startFromModel(CmsPage $model, string $locale, string $title): CmsPage
    {
        if (1 !== $model->getModel()) {
            throw new \LogicException(\sprintf('CMS page #%d is not the model of a type.', $model->getId()));
        }

        $page = $this->copyOf($model, '', visible: true, titles: [$locale => trim($title)]);

        $this->activityLog->record('CREATE', (int) $page->getId(), \sprintf('CMS page #%d started from the model of the type "%s"', $page->getId(), $model->getPageType()));

        return $page;
    }

    /**
     * @param array<string, string> $titles the title of the copy in a language, over the one of the page
     */
    private function copyOf(CmsPage $page, string $titleSuffix, bool $visible, array $titles = []): CmsPage
    {
        $copyId = $this->transactions->run(function () use ($page, $titleSuffix, $visible, $titles): int {
            $source = $this->pages->find((int) $page->getId()) ?? throw new \InvalidArgumentException(\sprintf('No CMS page #%d.', $page->getId()));
            $author = $this->authorship->author();

            $copyId = $this->pages->create(new NewPage(
                parent: $source->parent,
                position: $source->position + 1,
                visible: $visible ? 1 : 0,
                pageType: $source->pageType,
                titleBand: $source->titleBand,
                fields: $source->fields,
                imageId: $source->imageId,
                tagId: $source->tagId,
                createdBy: $author,
            ));

            foreach ($this->languages->active() as $language) {
                $texts = $this->pages->textsIn($source->id, $language->locale);
                $title = trim((string) $texts->title);

                if ('' === $title && !isset($titles[$language->locale])) {
                    continue;
                }

                // `slug`, `fixed_url` and `canonical` are not copied: they point at this exact page.
                $this->pages->writeTexts($copyId, new StoredPageTexts(
                    $language->locale,
                    $titles[$language->locale] ?? $title.$titleSuffix,
                    null,
                    null,
                    $texts->chapo,
                    $texts->description,
                    $texts->metaTitle,
                    $texts->metaDescription,
                    $texts->ogTitle,
                    $texts->ogDescription,
                    $texts->ogImageId,
                    $texts->twitterCard,
                    null,
                    $texts->noindex,
                    $texts->nofollow,
                    $texts->translatedFields,
                ), $author);
            }

            $copy = CmsPageQuery::create()->findPk($copyId) ?? throw new \LogicException(\sprintf('CMS page #%d was not written.', $copyId));
            $contents = CmsPageContentQuery::create()->filterByPageId($page->getId())->find();

            foreach ($contents as $content) {
                $copied = (new CmsPageContent())
                    ->setPageId($copyId)
                    ->setLocale($content->getLocale())
                    ->setDraftDocument($content->getDraftDocument() ?? $content->getPublishedDocument())
                    ->setDraftHtml($content->getDraftHtml() ?? $content->getPublishedHtml())
                    ->setDraftProvenance(null !== $content->getDraftDocument() ? $content->getDraftProvenance() : $content->getPublishedProvenance())
                    ->setDraftUpdatedBy($author);

                // The copy of a translation is a translation of the copy of its
                // source: same words, same source language. Only when the draft
                // is the one the link was taken from.
                if (null !== $content->getDraftDocument()) {
                    $copied->setTranslatedFrom($content->getTranslatedFrom())->setSourceFingerprint($this->fingerprintForCopy($content, $copyId));
                }

                $copied->save(Propel::getConnection('TheliaMain'));

                $this->urls->refresh($copy, (string) $content->getLocale());
            }

            // Last before the commit: the files it copies are not undone by a
            // rollback, so nothing that may still fail comes after it.
            $this->documents->copyAll((int) $page->getId(), $copyId);

            return $copyId;
        });

        return CmsPageQuery::create()->findPk($copyId) ?? throw new \LogicException(\sprintf('CMS page #%d was not written.', $copyId));
    }

    /**
     * What the copy of a translation records of its source: the same sections,
     * and the header of the copy of the source, which is not the original's
     * (the title of a copy carries a suffix).
     */
    private function fingerprintForCopy(CmsPageContent $content, int $copyId): ?string
    {
        $recorded = $content->getSourceFingerprint();

        if (null === $recorded || '' === (string) $content->getTranslatedFrom()) {
            return $recorded;
        }

        $held = $this->pages->textsIn($copyId, (string) $content->getTranslatedFrom());

        return $this->freshness->withHeader($recorded, (new PageHeader($held->title, $held->chapo, $held->description, $held->ogTitle, $held->ogDescription))->byColumn());
    }

    /**
     * A type has one model: two would leave the site guessing which one new
     * pages start from.
     */
    private function assertSoleModel(CmsPage $page): void
    {
        if (1 !== $page->getModel()) {
            return;
        }

        $model = $this->types->modelOf((string) $page->getPageType());

        if (null !== $model && (int) $model->getId() !== (int) $page->getId()) {
            throw new \LogicException(\sprintf('The page type "%s" has a model already.', $page->getPageType()));
        }
    }

    /**
     * Whether the title of the page, or what decides that it is online, is
     * about to change: a link to it, in a menu or a breadcrumb, shows both.
     */
    private function presenceChanges(CmsPage $page): bool
    {
        return $page->isColumnModified(CmsPageTableMap::COL_VISIBLE)
            || $page->isColumnModified(CmsPageTableMap::COL_PUBLISH_AT)
            || $page->isColumnModified(CmsPageTableMap::COL_UNPUBLISH_AT)
            || $page->getCurrentTranslation()->isColumnModified(CmsPageI18nTableMap::COL_TITLE);
    }

    /**
     * Makes this page the site home page.
     */
    public function setAsHome(CmsPage $page): void
    {
        $formerHome = (int) $this->settings->homePageId();
        $this->settings->saveHomePageId((int) $page->getId());
        $this->authorship->sign([(int) $page->getId()]);

        // The root of the site was filed under the former home page, and the
        // address of the new one now redirects there. Menus link the home page
        // to the root: the old home page would keep that link, the new one
        // would keep its own address.
        if ($formerHome !== (int) $page->getId()) {
            $this->invalidator->presenceChanged(...array_filter([$formerHome, (int) $page->getId()]));
        }

        $this->activityLog->record('UPDATE', (int) $page->getId(), \sprintf('CMS page #%d set as the home page', $page->getId()));
    }

    /**
     * A binned page can come back only if its parent is still in the tree —
     * otherwise it would reappear nowhere the editor can reach it.
     */
    public function isRestorable(CmsPage $page): bool
    {
        $parentId = (int) $page->getParent();

        if (0 === $parentId) {
            return true;
        }

        $parent = $this->pages->find($parentId);

        return null === $parent || null === $parent->deletedAt;
    }

    /**
     * The page and all of its descendants, parents before children.
     *
     * The walk stops on the pages it has already seen rather than after a fixed
     * number of levels. A depth limit looks like a safety net and is not one: it
     * is the pages below it that get left behind, still addressed and still
     * served, under a parent that has just gone to the bin. What has to be
     * bounded is a tree holding a cycle, which no depth a site could reach ever
     * describes.
     *
     * @return list<int>
     */
    private function branchIdsOf(int $pageId, bool $includeDeleted = false): array
    {
        $branch = [$pageId];
        $walked = [$pageId => true];
        $frontier = [$pageId];

        while ([] !== $frontier) {
            $children = $this->pages->childrenOf($frontier, inBin: $includeDeleted);
            $frontier = [];

            foreach ($children as $id) {
                if (isset($walked[$id])) {
                    continue;
                }

                $walked[$id] = true;
                $branch[] = $id;
                $frontier[] = $id;
            }
        }

        return $branch;
    }

    /**
     * The languages the page holds a content row in (the content stays on its model until lot J2b).
     *
     * @return list<string>
     */
    private function localesOfContents(int $pageId): array
    {
        $locales = CmsPageContentQuery::create()
            ->filterByPageId($pageId)
            ->select(['Locale'])
            ->find()
            ->toArray();

        return array_values(array_unique(array_map(strval(...), $locales)));
    }

    /**
     * @throws ModelPageSettingException when the page is the model of its type or a content of a kind
     */
    public function toggleVisibility(CmsPage $page): void
    {
        if (0 !== $page->getModel()) {
            throw ModelPageSettingException::visibility((int) $page->getId());
        }

        $visible = 1 === $page->getVisible() ? 0 : 1;

        $this->transactions->run(function () use ($page, $visible): void {
            $this->pages->setVisibility([(int) $page->getId()], 1 === $visible, $this->authorship->author());

            $this->transactions->afterCommit(function () use ($page, $visible): void {
                $this->invalidator->presenceChanged((int) $page->getId());

                $this->activityLog->record(
                    'UPDATE',
                    (int) $page->getId(),
                    \sprintf('CMS page #%d is now %s', $page->getId(), 1 === $visible ? 'online' : 'offline')
                );
            });
        });

        // The page in hand follows the table.
        $page->setVisible($visible);
    }

    /**
     * Puts several pages on the site, or takes them off it: a state set, not a
     * toggle, so a selection that mixes both ends up in the one asked. A page
     * already in that state is not written, nor the model of a type or a
     * content of a kind, which are never online as pages.
     *
     * @param list<CmsPage> $pages
     *
     * @return list<int> the pages whose visibility changed
     */
    public function setVisibility(array $pages, bool $visible): array
    {
        $changed = array_values(array_filter(
            $pages,
            static fn (CmsPage $page): bool => 0 === $page->getModel() && (1 === $page->getVisible()) !== $visible,
        ));

        if ([] === $changed) {
            return [];
        }

        $ids = array_map(static fn (CmsPage $page): int => (int) $page->getId(), $changed);

        $this->transactions->run(function () use ($ids, $visible): void {
            $this->pages->setVisibility($ids, $visible, $this->authorship->author());

            $this->transactions->afterCommit(function () use ($ids, $visible): void {
                $this->invalidator->presenceChanged(...$ids);
                $this->activityLog->record('UPDATE', $ids[0], \sprintf('CMS pages now %s: %s', $visible ? 'online' : 'offline', implode(', ', $ids)));
            });
        });

        return $ids;
    }

    /**
     * Gives several pages the same tag, or none: the tag they had is replaced,
     * not added to, since a page carries one tag.
     *
     * @param list<CmsPage> $pages
     *
     * @return list<int> the pages whose tag changed
     */
    public function setTag(array $pages, ?int $tagId): array
    {
        $changed = array_values(array_filter(
            $pages,
            static fn (CmsPage $page): bool => 0 === $page->getModel() && (null === $page->getTagId() ? null : (int) $page->getTagId()) !== $tagId,
        ));

        if ([] === $changed) {
            return [];
        }

        $ids = array_map(static fn (CmsPage $page): int => (int) $page->getId(), $changed);

        $this->transactions->run(function () use ($ids, $tagId): void {
            $this->pages->setTag($ids, $tagId, $this->authorship->author());

            $this->transactions->afterCommit(function () use ($ids, $tagId): void {
                // A tag is drawn by the lists of pages of the site, not by the links to a page.
                $this->invalidator->contentChanged(...$ids);
                $this->activityLog->record('UPDATE', $ids[0], \sprintf('CMS pages tagged %s: %s', null === $tagId ? 'with nothing' : '#'.$tagId, implode(', ', $ids)));
            });
        });

        return $ids;
    }

    /**
     * The pages `moveToTrash()` would put in the bin for each of these, each
     * counted once: a page selected with its parent goes with the parent.
     *
     * @param list<CmsPage> $pages
     *
     * @return list<int>
     */
    public function branchesOf(array $pages): array
    {
        $ids = [];

        foreach ($pages as $page) {
            if (isset($ids[(int) $page->getId()])) {
                continue;
            }

            foreach ($this->branchIdsOf((int) $page->getId()) as $id) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Moves a page one slot up or down among its siblings.
     */
    public function move(CmsPage $page, int $direction): void
    {
        $ordered = $this->pages->ordinaryChildrenOf((int) $page->getParent());
        $index = null;

        foreach ($ordered as $offset => $sibling) {
            if ($sibling->id === (int) $page->getId()) {
                $index = $offset;
                break;
            }
        }

        $target = $index + ($direction < 0 ? -1 : 1);

        if (null === $index || $target < 0 || $target >= \count($ordered)) {
            return;
        }

        [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];

        // Only the pages whose place changed are written, and they are the
        // ones changed by whoever moved this one.
        $places = [];

        foreach ($ordered as $offset => $sibling) {
            if ($sibling->position !== $offset + 1) {
                $places[] = new PagePlace($sibling->id, $sibling->parent, $offset + 1);
            }
        }

        $this->transactions->run(function () use ($places): void {
            $this->pages->arrange($places, $this->authorship->author());

            // A list of pages may run in the order of the tree.
            $this->transactions->afterCommit($this->invalidator->listsChanged(...));
        });
    }

    /**
     * Puts a page just before or after another one, or inside it as its first
     * page: the drop of a drag on the tree.
     *
     * A page that changes parent changes address, and so does every page under
     * it, in every language they answer in; the former addresses redirect to
     * the new ones. Written in one transaction: a branch half moved would answer
     * on addresses its parent no longer has. Whether the page may go there at all
     * (under itself, under a page of its own branch, under a page in the bin) is
     * for the caller to check, as the settings screen does with the same check.
     */
    public function place(CmsPage $page, CmsPage $target, PagePlacement $where): void
    {
        if ($target->getId() === $page->getId()) {
            return;
        }

        $parentId = $where->parentUnder((int) $target->getId(), (int) $target->getParent());
        $formerParentId = (int) $page->getParent();

        $rewritten = $this->transactions->run(function () use ($page, $target, $where, $parentId, $formerParentId): int {
            $moved = (int) $page->getId();
            // The order the tree shows them in.
            $siblings = array_values(array_filter(
                $this->pages->ordinaryChildrenOf($parentId),
                static fn ($sibling): bool => $sibling->id !== $moved,
            ));

            $targetIndex = array_search((int) $target->getId(), array_map(static fn ($sibling): int => $sibling->id, $siblings), true);
            $index = match ($where) {
                PagePlacement::Inside => 0,
                PagePlacement::Before => false === $targetIndex ? 0 : $targetIndex,
                PagePlacement::After => false === $targetIndex ? \count($siblings) : $targetIndex + 1,
            };

            $ordered = array_map(static fn ($sibling): array => [$sibling->id, $sibling->position], $siblings);
            array_splice($ordered, $index, 0, [[$moved, (int) $page->getPosition()]]);

            // Only the pages whose place changed are written, and they are the
            // ones changed by whoever moved this one.
            $places = [];

            foreach ($ordered as $offset => [$id, $position]) {
                if ($position !== $offset + 1 || ($id === $moved && $formerParentId !== $parentId)) {
                    $places[] = new PagePlace($id, $parentId, $offset + 1);
                }
            }

            $this->pages->arrange($places, $this->authorship->author());

            $rewritten = $formerParentId === $parentId ? 0 : $this->urls->rebuildSubtree($page);

            $this->transactions->afterCommit(function () use ($page, $parentId, $formerParentId, $rewritten): void {
                if ($formerParentId === $parentId) {
                    // A list of pages may run in the order of the tree.
                    $this->invalidator->listsChanged();

                    return;
                }

                // The page and the pages under it answer elsewhere, and the breadcrumbs
                // and menus that name them go through a new parent.
                $this->invalidator->presenceChanged((int) $page->getId());
                $this->activityLog->record('UPDATE', (int) $page->getId(), \sprintf('CMS page moved from under page %d to under page %d, %d address(es) rewritten', $formerParentId, $parentId, $rewritten));
            });

            return $rewritten;
        });

        // The page in hand follows the table.
        $page->setParent($parentId);
    }

    private function newPageOf(CmsPage $page, ?int $author): NewPage
    {
        return new NewPage(
            parent: (int) $page->getParent(),
            position: (int) $page->getPosition(),
            visible: (int) $page->getVisible(),
            pageType: (string) $page->getPageType(),
            model: (int) $page->getModel(),
            contentKind: $page->getContentKind(),
            titleBand: (int) $page->getTitleBand(),
            fields: $page->getFields(),
            imageId: null === $page->getImageId() ? null : (int) $page->getImageId(),
            tagId: null === $page->getTagId() ? null : (int) $page->getTagId(),
            publishAt: $page->getPublishAt(),
            unpublishAt: $page->getUnpublishAt(),
            createdBy: $author,
        );
    }

    private function settingsOf(CmsPage $page, ?int $author): PageSettings
    {
        return new PageSettings(
            (int) $page->getParent(),
            (string) $page->getPageType(),
            (int) $page->getVisible(),
            (int) $page->getTitleBand(),
            $page->getFields(),
            null === $page->getImageId() ? null : (int) $page->getImageId(),
            null === $page->getTagId() ? null : (int) $page->getTagId(),
            $page->getPublishAt(),
            $page->getUnpublishAt(),
            $author,
        );
    }

    /**
     * What the page in hand holds in a language, as one row of texts.
     */
    private function textsOf(CmsPage $page, string $locale): StoredPageTexts
    {
        $page->setLocale($locale);

        return new StoredPageTexts(
            $locale,
            $page->getTitle(),
            $page->getSlug(),
            $page->getFixedUrl(),
            $page->getChapo(),
            $page->getDescription(),
            $page->getMetaTitle(),
            $page->getMetaDescription(),
            $page->getOgTitle(),
            $page->getOgDescription(),
            null === $page->getOgImageId() ? null : (int) $page->getOgImageId(),
            $page->getTwitterCard(),
            $page->getCanonical(),
            (int) $page->getNoindex(),
            (int) $page->getNofollow(),
            $page->getTranslatedFields(),
        );
    }

    /**
     * The page in hand reads what the table now holds: it is no longer new, and the texts of the language it carried
     * as unsaved are the ones just written (a later save of the page in hand writes only what is changed after it).
     */
    private function followWrite(CmsPage $page, string $locale): void
    {
        $page->setNew(false);
        $page->reload();
        $page->setLocale($locale);
        $translation = $page->getTranslation($locale);
        $translation->setNew(false);
        $translation->resetModified();
    }

    private function contentFor(CmsPage $page, string $locale): CmsPageContent
    {
        $content = CmsPageContentQuery::create()
            ->filterByPageId($page->getId())
            ->filterByLocale($locale)
            ->findOne();

        return $content ?? (new CmsPageContent())->setPageId($page->getId())->setLocale($locale);
    }

    /**
     * Whether the author may go beyond the standard allow list — embedding an
     * iframe, essentially. Anything else the editor produces is filtered the
     * same way for everyone.
     */
    private function mayPublishCustomCode(): bool
    {
        return $this->content->mayPublishCustomCode();
    }
}

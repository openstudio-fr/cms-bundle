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
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\DocumentRenderer;
use OpenStudio\CmsBundle\Content\DocumentValidator;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Editing\PublishedRendering;
use OpenStudio\CmsBundle\Content\Editing\StaleDraftException;
use OpenStudio\CmsBundle\Content\Editing\TranslationFreshness;
use OpenStudio\CmsBundle\Content\InvalidDocumentException;
use OpenStudio\CmsBundle\Content\Pipeline\PageContentNormalizer;
use OpenStudio\CmsBundle\Content\Pipeline\PublishedContentSanitizer;
use OpenStudio\CmsBundle\Generation\HeaderOutcome;
use OpenStudio\CmsBundle\Generation\PageHeader;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Admin\AccessibilityException;
use OpenStudio\CmsBundle\Page\Admin\DraftRendering;
use OpenStudio\CmsBundle\Page\Admin\EmptyPageContentException;
use OpenStudio\CmsBundle\Page\Admin\HeadingStructureException;
use OpenStudio\CmsBundle\Page\Admin\MissingPageFieldsException;
use OpenStudio\CmsBundle\Page\Admin\ModelPagePublicationException;
use OpenStudio\CmsBundle\Page\Admin\ModelPageSettingException;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Page\Admin\PagePlacement;
use OpenStudio\CmsBundle\Page\Admin\PlaceholderPageContentException;
use OpenStudio\CmsBundle\Page\CmsUrlService;
use OpenStudio\CmsBundle\Page\Field\PageFields;
use OpenStudio\CmsBundle\Page\Field\WrittenFields;
use OpenStudio\CmsBundle\Page\PageAuthorship;
use OpenStudio\CmsBundle\Page\PageInvalidator;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\NewPageContent;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PagePlace;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSettings;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Storage\Transactions;
use TheliaCMS\Catalogue\Admin\ContentTargets;
use TheliaCMS\Page\Document\PageDocumentWriter;

/**
 * Every write to a page goes through here, so the side effects that must travel
 * with a change — rewritten URLs, revision snapshots, search payload — cannot
 * be forgotten by a caller.
 *
 * The rows of `cms_page` and `cms_page_i18n` are written through PageRows and
 * the content rows through PageContentRows, inside one unit of work
 * (Storage\Transactions), and the cache purge and the activity log run once it
 * has committed. A page is named by its id: the writer reads what it needs
 * from the table, and the caller reads the page again where it shows it.
 */
final readonly class CmsPageWriter
{
    public function __construct(
        private Languages $languages,
        private CmsSettings $settings,
        private CmsUrlService $urls,
        private PageAuthorship $authorship,
        private ActivityLog $activityLog,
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
        private PageContentRows $contents,
    ) {
    }

    /**
     * Saves the settings of a page in a language, the page created when no id is given, and gives its id.
     *
     * The form is what a screen set; none keeps what the table holds (a new page then starts from the defaults of
     * `NewPage`). The title is the one of the draft, the slug is given to the address service.
     *
     * @throws \InvalidArgumentException when the page does not exist
     */
    public function saveDraft(?int $pageId, string $locale, PageDraft $draft, ?PageForm $form = null): int
    {
        return $this->transactions->run(function () use ($pageId, $locale, $draft, $form): int {
            $wasNew = null === $pageId;
            $stored = $wasNew ? null : $this->pages->find($pageId) ?? throw new \InvalidArgumentException(\sprintf('No CMS page #%d.', $pageId));
            $formerTexts = $wasNew ? new StoredPageTexts($locale) : $this->pages->textsIn($pageId, $locale);
            // Read before anything is written: it is what says whether this save
            // moved the page, and therefore whether the pages under it have to
            // follow.
            $formerAddress = $wasNew ? null : $this->addresses->current($pageId, $locale);

            $pageType = null === $form ? (null === $stored ? 'default' : $stored->pageType) : $form->pageType;
            // Read before the write: whether the menus and the breadcrumbs that
            // name this page have to follow.
            $presenceChanged = null !== $stored && $this->presenceChanges($stored, $formerTexts, $form, $draft);
            $this->assertSoleModel($pageId, $pageType, null === $stored ? (null === $form ? 0 : $form->model) : $stored->model);
            // Written on every save, values or not: a page whose type changed
            // drops here the values the new type does not define.
            $written = $this->fields->merged($pageType, $stored?->fields, $formerTexts->translatedFields, $locale, $draft->fields ?? []);

            // The summary and the description are HTML a theme prints as it
            // is: they go through the filter the page content goes through.
            $mayPublishCustomCode = $this->mayPublishCustomCode();
            $texts = $this->textsToWrite($formerTexts, $form, $draft, $written, $mayPublishCustomCode);
            $author = $this->authorship->author();

            if (null === $stored) {
                // None: the defaults of a new page, which are the ones of the form.
                $new = $form ?? new PageForm();
                $pageId = $this->pages->create(new NewPage(
                    parent: $new->parent,
                    visible: $new->visible,
                    pageType: $pageType,
                    model: $new->model,
                    titleBand: $new->titleBand,
                    fields: $written->fields,
                    imageId: $new->imageId,
                    tagId: $new->tagId,
                    publishAt: $new->publishAt,
                    unpublishAt: $new->unpublishAt,
                    createdBy: $author,
                ));
            } else {
                $this->pages->saveSettings($stored->id, new PageSettings(
                    null === $form ? $stored->parent : $form->parent,
                    $pageType,
                    null === $form ? $stored->visible : $form->visible,
                    null === $form ? $stored->titleBand : $form->titleBand,
                    $written->fields,
                    null === $form ? $stored->imageId : $form->imageId,
                    null === $form ? $stored->tagId : $form->tagId,
                    null === $form ? $stored->publishAt : $form->publishAt,
                    null === $form ? $stored->unpublishAt : $form->unpublishAt,
                    $author,
                ));
            }

            $this->pages->writeTexts($pageId, $texts, $author);

            // The content itself belongs to the builder screen. The row is
            // still created here: it is what tells the module which locales a
            // page exists in, when URLs are regenerated.
            $this->contents->ensure($pageId, $locale);

            $address = $this->urls->refresh($pageId, $locale, $draft->slug);

            // The page changed parent, or was renamed: either way the addresses
            // of the pages under it were built from the one it no longer has, and
            // so were its own addresses in the other languages. Done inside the
            // transaction of the save, because a subtree half re-addressed is a
            // site where some pages answer and others do not.
            if (null !== $formerAddress && $formerAddress !== $address) {
                $this->urls->rebuildSubtree($pageId);
            } elseif (null === $formerAddress && !$wasNew) {
                // A first address in this locale: the pages under it translated
                // before it answer at the root of that language until then.
                $this->urls->rebuildDescendants($pageId, $locale);
            }

            $id = $pageId;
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

            return $id;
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
    public function saveContent(int $pageId, string $locale, Document $document, ?string $provenance = null, ?int $readVersion = null): void
    {
        $this->content->saveContent($this->targets->forPage($pageId, $locale), $document, $provenance, $readVersion);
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
    public function saveSeo(int $pageId, string $locale, array $proposed): array
    {
        $texts = $this->pages->textsIn($pageId, $locale);
        $changes = [];
        $written = [];

        if ('' === trim((string) $texts->metaTitle) && '' !== ($proposed['meta_title'] ?? '')) {
            $changes['metaTitle'] = $proposed['meta_title'];
            $written[] = 'meta_title';
        }

        if ('' === trim((string) $texts->metaDescription) && '' !== ($proposed['meta_description'] ?? '')) {
            $changes['metaDescription'] = $proposed['meta_description'];
            $written[] = 'meta_description';
        }

        if ([] === $written) {
            return [];
        }

        $this->transactions->run(function () use ($pageId, $locale, $texts, $changes, $written): void {
            $this->pages->writeTexts($pageId, $this->withTexts($texts, $changes), $this->authorship->author());

            $this->transactions->afterCommit(function () use ($pageId, $locale, $written): void {
                $this->invalidator->contentChanged($pageId);
                $this->activityLog->record('UPDATE', $pageId, \sprintf('CMS page #%d %s written in %s', $pageId, implode(' and ', $written), $locale));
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
    public function saveTranslatedHeader(int $pageId, string $locale, PageHeader $proposed): HeaderOutcome
    {
        return $this->headers->write($pageId, $locale, $proposed);
    }

    /**
     * Keeps the draft as it is before a generation replaces it, which
     * `restoreDraft()` puts back.
     */
    public function keepDraft(int $pageId, string $locale): void
    {
        $this->content->keepDraft($this->targets->forPage($pageId, $locale));
    }

    /**
     * The drafts kept for this page in this language, the latest first.
     *
     * @return list<array{id: int, date: \DateTimeInterface|null, sections: int}>
     */
    public function previousDrafts(int $pageId, string $locale): array
    {
        return $this->content->previousDrafts($this->targets->forPage($pageId, $locale));
    }

    /**
     * Puts a kept draft back as the draft, the current one kept in its
     * place: a restore is undone the same way.
     *
     * @throws \InvalidArgumentException when the revision is not a kept draft of this page in this language
     * @throws InvalidDocumentException  when the kept document no longer passes
     */
    public function restoreDraft(int $pageId, string $locale, int $revisionId, ?int $readVersion = null): void
    {
        $this->content->restoreDraft($this->targets->forPage($pageId, $locale), $revisionId, $readVersion);
    }

    /**
     * Sets the values of the fields of a page in this language, the others
     * kept: what the generator wrote along with the document. Like the other
     * settings of a page, they are live as soon as they are saved.
     *
     * @param array<string, mixed> $values
     *
     * @throws \OpenStudio\CmsBundle\Page\Field\InvalidFieldsException when a value is not one its field takes
     */
    public function saveFields(int $pageId, string $locale, array $values): void
    {
        $this->transactions->run(function () use ($pageId, $locale, $values): void {
            $stored = $this->pages->find($pageId) ?? throw new \InvalidArgumentException(\sprintf('No CMS page #%d.', $pageId));
            $texts = $this->pages->textsIn($pageId, $locale);
            $written = $this->fields->merged($stored->pageType, $stored->fields, $texts->translatedFields, $locale, $values);

            // The values of the language go with its texts (`translated_fields`), the values shared by the languages are the page's.
            $this->pages->writeFields($pageId, $written->fields, $this->authorship->author());
            $this->pages->writeTexts($pageId, $this->withTexts($texts, ['translatedFields' => $written->translatedFields]), $this->authorship->author());

            $this->transactions->afterCommit(function () use ($pageId, $locale): void {
                $this->invalidator->contentChanged($pageId);
                $this->activityLog->record('UPDATE', $pageId, \sprintf('CMS page #%d fields written in %s', $pageId, $locale));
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
    public function renderDraftAgain(int $pageId, string $locale): DraftRendering
    {
        $content = $this->contents->find($pageId, $locale);
        $document = Document::fromJson($content?->draftDocument);

        if (null === $document) {
            return DraftRendering::NoDraft;
        }

        $stored = $content->draftHtml;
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
        try {
            $this->transactions->run(function () use ($pageId, $locale, $content, $html): void {
                $this->contents->claimDraft($pageId, $locale, $content->draftVersion);
                $this->contents->rewriteDraftHtml($pageId, $locale, $html);
            });
        } catch (StaleDraftException) {
            return DraftRendering::ChangedMeanwhile;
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
    public function renderPublishedAgain(int $pageId, string $locale, bool $write = true): PublishedRendering
    {
        return $this->content->renderPublishedAgain($this->targets->forPage($pageId, $locale), $write);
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
    public function publish(int $pageId, string $locale, ?int $readVersion = null): array
    {
        return $this->content->publish($this->targets->forPage($pageId, $locale), $readVersion);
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
    public function assertPublishable(int $pageId, string $locale): array
    {
        return $this->content->assertPublishable($this->targets->forPage($pageId, $locale));
    }

    public function unpublish(int $pageId, string $locale): void
    {
        $this->content->unpublish($this->targets->forPage($pageId, $locale));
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
    public function removeProvenance(int $pageId, string $locale, ?int $readVersion = null): bool
    {
        $content = $this->contents->find($pageId, $locale);

        if (null === $content || (null === $content->draftProvenance && null === $content->publishedProvenance)) {
            return false;
        }

        $wasOnline = null !== $content->publishedProvenance;

        $this->transactions->run(function () use ($pageId, $locale, $readVersion): void {
            $this->contents->claimDraft($pageId, $locale, $readVersion);
            $this->contents->removeProvenance($pageId, $locale);
        });
        $this->authorship->sign([$pageId]);

        if ($wasOnline) {
            $this->invalidator->contentChanged($pageId);
        }

        $this->activityLog->record('UPDATE', $pageId, \sprintf('CMS page #%d: AI mark removed in %s', $pageId, $locale));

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
    public function moveToTrash(int $pageId): array
    {
        $page = $this->pages->find($pageId) ?? throw new \InvalidArgumentException(\sprintf('No CMS page #%d.', $pageId));

        // The model of a type goes with its type, a content of a kind is not a page to remove.
        if (0 !== $page->model) {
            throw ModelPageSettingException::trash($pageId);
        }

        return $this->transactions->run(function () use ($pageId): array {
            $ids = $this->branchIdsOf($pageId);
            $this->pages->moveToBin($ids, $this->authorship->author());
            // In the unit of the bin: a page that leaves the tree and keeps its addresses would route visitors to nothing.
            $removed = $this->addresses->removeOfPages($ids);

            $this->transactions->afterCommit(function () use ($ids, $pageId, $removed): void {
                $this->invalidator->presenceChanged(...$ids);
                $this->activityLog->record('DELETE', $pageId, \sprintf('CMS pages moved to the bin: %s%s', implode(', ', $ids), $removed->logNote()));
            });

            return $ids;
        });
    }

    /**
     * Restores a page and everything binned underneath it. A descendant whose
     * own parent is still in the bin stays there: restoring it would put it
     * back in the tree under a page nobody can see.
     */
    public function restore(int $pageId, string $locale): void
    {
        if (!$this->isRestorable($pageId)) {
            throw new \DomainException('Restore the parent page first: this page would come back under a page that is still in the bin.');
        }

        $this->transactions->run(function () use ($pageId, $locale): void {
            $restored = $this->branchIdsOf($pageId, includeDeleted: true);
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

            $this->transactions->afterCommit(function () use ($pageId, $restored): void {
                $this->invalidator->presenceChanged(...$restored);
                $this->activityLog->record('RESTORE', $pageId, \sprintf('CMS page #%d restored from the bin', $pageId));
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
    public function duplicate(int $pageId, string $locale, string $titleSuffix): int
    {
        $copyId = $this->copyOf($pageId, ' '.$titleSuffix, visible: false);

        $this->activityLog->record('CREATE', $copyId, \sprintf('CMS page #%d duplicated from #%d', $copyId, $pageId));

        return $copyId;
    }

    /**
     * The model of a page type: a page of that type nobody publishes, holding
     * the demo content its pages start from. Kept at the root of the tree,
     * offline, out of the page list.
     *
     * @throws \LogicException when the type has a model already
     */
    public function createModel(string $pageType, string $locale, string $title): int
    {
        if (null !== $this->types->modelOf($pageType)) {
            throw new \LogicException(\sprintf('The page type "%s" has a model already.', $pageType));
        }

        return $this->saveDraft(null, $locale, new PageDraft(title: $title), new PageForm(visible: 0, pageType: $pageType, model: 1));
    }

    /**
     * A new page of the type of this model: its content in every language,
     * its fields, its settings, as a draft at the root of the tree, named
     * in this language as the editor asked. Online once published, like any
     * page created in the back office.
     *
     * @throws \LogicException when the page is not a model
     */
    public function startFromModel(int $modelId, string $locale, string $title): int
    {
        $model = $this->pages->find($modelId);

        if (null === $model || 1 !== $model->model) {
            throw new \LogicException(\sprintf('CMS page #%d is not the model of a type.', $modelId));
        }

        $pageId = $this->copyOf($modelId, '', visible: true, titles: [$locale => trim($title)]);

        $this->activityLog->record('CREATE', $pageId, \sprintf('CMS page #%d started from the model of the type "%s"', $pageId, $model->pageType));

        return $pageId;
    }

    /**
     * @param array<string, string> $titles the title of the copy in a language, over the one of the page
     */
    private function copyOf(int $pageId, string $titleSuffix, bool $visible, array $titles = []): int
    {
        return $this->transactions->run(function () use ($pageId, $titleSuffix, $visible, $titles): int {
            $source = $this->pages->find($pageId) ?? throw new \InvalidArgumentException(\sprintf('No CMS page #%d.', $pageId));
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

            foreach ($this->contents->locales($pageId) as $contentLocale) {
                $content = $this->contents->find($pageId, $contentLocale) ?? throw new \LogicException(\sprintf('CMS page #%d holds no content in %s.', $pageId, $contentLocale));
                $hasDraft = null !== $content->draftDocument;

                // The copy of a translation is a translation of the copy of its
                // source: same words, same source language. Only when the draft
                // is the one the link was taken from.
                $this->contents->create(new NewPageContent(
                    $copyId,
                    $contentLocale,
                    $content->draftDocument ?? $content->publishedDocument,
                    $content->draftHtml ?? $content->publishedHtml,
                    $hasDraft ? $content->draftProvenance : $content->publishedProvenance,
                    $author,
                    $hasDraft ? $content->translatedFrom : null,
                    $hasDraft ? $this->fingerprintForCopy($content, $copyId) : null,
                ));

                $this->urls->refresh($copyId, $contentLocale);
            }

            // Last before the commit: the files it copies are not undone by a
            // rollback, so nothing that may still fail comes after it.
            $this->documents->copyAll($pageId, $copyId);

            return $copyId;
        });
    }

    /**
     * What the copy of a translation records of its source: the same sections,
     * and the header of the copy of the source, which is not the original's
     * (the title of a copy carries a suffix).
     */
    private function fingerprintForCopy(StoredPageContent $content, int $copyId): ?string
    {
        $recorded = $content->sourceFingerprint;

        if (null === $recorded || '' === (string) $content->translatedFrom) {
            return $recorded;
        }

        $held = $this->pages->textsIn($copyId, (string) $content->translatedFrom);

        return $this->freshness->withHeader($recorded, (new PageHeader($held->title, $held->chapo, $held->description, $held->ogTitle, $held->ogDescription))->byColumn());
    }

    /**
     * A type has one model: two would leave the site guessing which one new
     * pages start from.
     */
    private function assertSoleModel(?int $pageId, string $pageType, int $model): void
    {
        if (1 !== $model) {
            return;
        }

        $existing = $this->types->modelOf($pageType);

        if (null !== $existing && $existing->id !== $pageId) {
            throw new \LogicException(\sprintf('The page type "%s" has a model already.', $pageType));
        }
    }

    /**
     * Whether the title of the page, or what decides that it is online, is
     * about to change: a link to it, in a menu or a breadcrumb, shows both.
     *
     * The form is compared with the table the way the modified flags of the model compared a value set with the one
     * loaded: a window moved by a microsecond counts, and a title written in a language the page has no row for
     * counts (nothing was there to equal it).
     */
    private function presenceChanges(StoredPage $stored, StoredPageTexts $formerTexts, ?PageForm $form, PageDraft $draft): bool
    {
        return $formerTexts->title !== $draft->title
            || (null !== $form && (
                $stored->visible !== $form->visible
                || self::datesDiffer($stored->publishAt, $form->publishAt)
                || self::datesDiffer($stored->unpublishAt, $form->unpublishAt)
            ));
    }

    private static function datesDiffer(?\DateTimeInterface $stored, ?\DateTimeInterface $set): bool
    {
        return null === $stored || null === $set
            ? $stored !== $set
            : $stored->format('Y-m-d H:i:s.u') !== $set->format('Y-m-d H:i:s.u');
    }

    /**
     * Makes this page the site home page.
     */
    public function setAsHome(int $pageId): void
    {
        $formerHome = (int) $this->settings->homePageId();
        $this->settings->saveHomePageId($pageId);
        $this->authorship->sign([$pageId]);

        // The root of the site was filed under the former home page, and the
        // address of the new one now redirects there. Menus link the home page
        // to the root: the old home page would keep that link, the new one
        // would keep its own address.
        if ($formerHome !== $pageId) {
            $this->invalidator->presenceChanged(...array_filter([$formerHome, $pageId]));
        }

        $this->activityLog->record('UPDATE', $pageId, \sprintf('CMS page #%d set as the home page', $pageId));
    }

    /**
     * A binned page can come back only if its parent is still in the tree —
     * otherwise it would reappear nowhere the editor can reach it.
     */
    public function isRestorable(int $pageId): bool
    {
        $parentId = $this->pages->find($pageId)->parent ?? 0;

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
     * The languages the page holds a content row in.
     *
     * @return list<string>
     */
    private function localesOfContents(int $pageId): array
    {
        return $this->contents->locales($pageId);
    }

    /**
     * @throws ModelPageSettingException when the page is the model of its type or a content of a kind
     */
    public function toggleVisibility(int $pageId): void
    {
        $this->transactions->run(function () use ($pageId): void {
            $page = $this->pages->find($pageId) ?? throw new \InvalidArgumentException(\sprintf('No CMS page #%d.', $pageId));

            if (0 !== $page->model) {
                throw ModelPageSettingException::visibility($pageId);
            }

            $visible = 1 === $page->visible ? 0 : 1;

            $this->pages->setVisibility([$pageId], 1 === $visible, $this->authorship->author());

            $this->transactions->afterCommit(function () use ($pageId, $visible): void {
                $this->invalidator->presenceChanged($pageId);

                $this->activityLog->record(
                    'UPDATE',
                    $pageId,
                    \sprintf('CMS page #%d is now %s', $pageId, 1 === $visible ? 'online' : 'offline')
                );
            });
        });
    }

    /**
     * Puts several pages on the site, or takes them off it: a state set, not a
     * toggle, so a selection that mixes both ends up in the one asked. A page
     * already in that state is not written, nor the model of a type or a
     * content of a kind, which are never online as pages.
     *
     * @param list<int> $pageIds
     *
     * @return list<int> the pages whose visibility changed
     */
    public function setVisibility(array $pageIds, bool $visible): array
    {
        $found = $this->pages->findMany($pageIds);
        $ids = array_values(array_filter(
            array_unique($pageIds),
            static fn (int $id): bool => isset($found[$id]) && 0 === $found[$id]->model && (1 === $found[$id]->visible) !== $visible,
        ));

        if ([] === $ids) {
            return [];
        }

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
     * @param list<int> $pageIds
     *
     * @return list<int> the pages whose tag changed
     */
    public function setTag(array $pageIds, ?int $tagId): array
    {
        $found = $this->pages->findMany($pageIds);
        $ids = array_values(array_filter(
            array_unique($pageIds),
            static fn (int $id): bool => isset($found[$id]) && 0 === $found[$id]->model && $found[$id]->tagId !== $tagId,
        ));

        if ([] === $ids) {
            return [];
        }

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
     * @param list<int> $pageIds
     *
     * @return list<int>
     */
    public function branchesOf(array $pageIds): array
    {
        $ids = [];

        foreach ($pageIds as $pageId) {
            if (isset($ids[$pageId])) {
                continue;
            }

            foreach ($this->branchIdsOf($pageId) as $id) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Moves a page one slot up or down among its siblings.
     */
    public function move(int $pageId, int $direction): void
    {
        $page = $this->pages->find($pageId) ?? throw new \InvalidArgumentException(\sprintf('No CMS page #%d.', $pageId));
        $ordered = $this->pages->ordinaryChildrenOf($page->parent);
        $index = null;

        foreach ($ordered as $offset => $sibling) {
            if ($sibling->id === $pageId) {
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
    public function place(int $pageId, int $targetId, PagePlacement $where): void
    {
        if ($targetId === $pageId) {
            return;
        }

        $this->transactions->run(function () use ($pageId, $targetId, $where): void {
            $found = $this->pages->findMany([$pageId, $targetId]);
            $page = $found[$pageId] ?? throw new \InvalidArgumentException(\sprintf('No CMS page #%d.', $pageId));
            $target = $found[$targetId] ?? throw new \InvalidArgumentException(\sprintf('No CMS page #%d.', $targetId));

            $parentId = $where->parentUnder($targetId, $target->parent);
            $formerParentId = $page->parent;
            // The order the tree shows them in.
            $siblings = array_values(array_filter(
                $this->pages->ordinaryChildrenOf($parentId),
                static fn ($sibling): bool => $sibling->id !== $pageId,
            ));

            $targetIndex = array_search($targetId, array_map(static fn ($sibling): int => $sibling->id, $siblings), true);
            $index = match ($where) {
                PagePlacement::Inside => 0,
                PagePlacement::Before => false === $targetIndex ? 0 : $targetIndex,
                PagePlacement::After => false === $targetIndex ? \count($siblings) : $targetIndex + 1,
            };

            $ordered = array_map(static fn ($sibling): array => [$sibling->id, $sibling->position], $siblings);
            array_splice($ordered, $index, 0, [[$pageId, $page->position]]);

            // Only the pages whose place changed are written, and they are the
            // ones changed by whoever moved this one.
            $places = [];

            foreach ($ordered as $offset => [$id, $position]) {
                if ($position !== $offset + 1 || ($id === $pageId && $formerParentId !== $parentId)) {
                    $places[] = new PagePlace($id, $parentId, $offset + 1);
                }
            }

            $this->pages->arrange($places, $this->authorship->author());

            $rewritten = $formerParentId === $parentId ? 0 : $this->urls->rebuildSubtree($pageId);

            $this->transactions->afterCommit(function () use ($pageId, $parentId, $formerParentId, $rewritten): void {
                if ($formerParentId === $parentId) {
                    // A list of pages may run in the order of the tree.
                    $this->invalidator->listsChanged();

                    return;
                }

                // The page and the pages under it answer elsewhere, and the breadcrumbs
                // and menus that name them go through a new parent.
                $this->invalidator->presenceChanged($pageId);
                $this->activityLog->record('UPDATE', $pageId, \sprintf('CMS page moved from under page %d to under page %d, %d address(es) rewritten', $formerParentId, $parentId, $rewritten));
            });
        });
    }

    /**
     * The row of texts a save writes in a language: the one the table holds, or the form's where one is given, with
     * the title of the draft, the summary and the description filtered, and the translated fields written.
     */
    private function textsToWrite(StoredPageTexts $former, ?PageForm $form, PageDraft $draft, WrittenFields $written, bool $mayPublishCustomCode): StoredPageTexts
    {
        $changes = [
            'title' => $draft->title,
            'translatedFields' => $written->translatedFields,
        ];

        if (null !== $form) {
            $changes += [
                'fixedUrl' => $form->fixedUrl,
                'chapo' => $form->chapo,
                'description' => $form->description,
                'metaTitle' => $form->metaTitle,
                'metaDescription' => $form->metaDescription,
                'ogTitle' => $form->ogTitle,
                'ogDescription' => $form->ogDescription,
                'ogImageId' => $form->ogImageId,
                'twitterCard' => $form->twitterCard,
                'canonical' => $form->canonical,
                'noindex' => $form->noindex,
                'nofollow' => $form->nofollow,
            ];
        }

        $texts = $this->withTexts($former, $changes);

        return $this->withTexts($texts, [
            'chapo' => $this->sanitizer->html($texts->chapo, $mayPublishCustomCode),
            'description' => $this->sanitizer->html($texts->description, $mayPublishCustomCode),
        ]);
    }

    /**
     * The same row of texts with these columns set, by property name.
     *
     * @param array<string, mixed> $changes
     */
    private function withTexts(StoredPageTexts $texts, array $changes): StoredPageTexts
    {
        return new StoredPageTexts(...[...get_object_vars($texts), ...$changes]);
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

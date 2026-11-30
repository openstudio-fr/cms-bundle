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

namespace OpenStudio\CmsBundle\Page\Kind;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Content\Kind\ContentKind;
use OpenStudio\CmsBundle\Content\Kind\ContentKinds;
use OpenStudio\CmsBundle\Content\Kind\KindContentDeletionRefusedException;
use OpenStudio\CmsBundle\Content\Kind\KindContentNotFoundException;
use OpenStudio\CmsBundle\Content\Kind\PageCannotBeAdoptedException;
use OpenStudio\CmsBundle\Content\Kind\UnknownContentKindException;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\MenuTargetType;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Page\PageAuthorship;
use OpenStudio\CmsBundle\Page\PageInvalidator;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Storage\Transactions;

/**
 * What a module does with its contents of a kind: make one, find them, read
 * what is published, send one to the bin and bring it back, and take a page of
 * the site in as one without losing what was written on it.
 *
 * A content is the hidden page of the kind (`ContentKind`); it is written on
 * the content screen of the pages, so nothing here writes a document. Every
 * read leaves out the other kinds, the pages and the bin. A content is handed
 * over as the row of the table (`StoredPage`), its texts are read by `PageRows::textsIn()`.
 * Every gesture is one unit of work (`Storage\Transactions`); the purge of the
 * cache and the line of the log wait for its end.
 */
final readonly class KindContents
{
    public function __construct(
        private ContentKinds $kinds,
        private PageAuthorship $authorship,
        private CachePurger $httpCache,
        private PageInvalidator $invalidator,
        private MenuCache $menuCache,
        private MenuRows $menuRows,
        private FormRows $forms,
        private ActivityLog $activityLog,
        private CmsSettings $settings,
        private PageAddresses $addresses,
        private PageRows $pages,
        private PageContentRows $contents,
        private PageSearchRows $search,
        private Transactions $transactions,
    ) {
    }

    /**
     * A content with no address, written by hand rather than through
     * `CmsPageWriter::saveDraft()`, which gives a page its address.
     *
     * @param array<string, string> $titles by locale, the name the content screen shows in that language
     *
     * @throws UnknownContentKindException when no active module declares the code
     * @throws \InvalidArgumentException   when no title is given
     */
    public function create(string $code, array $titles): StoredPage
    {
        $kind = $this->kinds->get($code);
        $titles = array_filter($titles, static fn (string $title): bool => '' !== trim($title));

        if ([] === $titles) {
            throw new \InvalidArgumentException('A content of a kind needs a title in at least one language.');
        }

        $author = $this->authorship->author();

        $id = $this->transactions->run(function () use ($kind, $titles, $author): int {
            $id = $this->pages->create(new NewPage(visible: 0, model: ContentKinds::MODEL, contentKind: $kind->code(), createdBy: $author));

            foreach ($titles as $locale => $title) {
                $this->pages->writeTexts($id, new StoredPageTexts((string) $locale, title: $title), $author);
            }

            $this->transactions->afterCommit(fn () => $this->activityLog->record('CREATE', $id, \sprintf('%s created', $kind->activityName())));

            return $id;
        });

        return $this->read($id);
    }

    /**
     * @throws UnknownContentKindException when no active module declares the code
     */
    public function find(string $code, int $id): ?StoredPage
    {
        return $this->contentOf($this->kinds->get($code), $id);
    }

    /**
     * @return list<StoredPage> by id
     *
     * @throws UnknownContentKindException when no active module declares the code
     */
    public function all(string $code): array
    {
        return $this->pages->ofKind($this->kinds->get($code)->code());
    }

    /**
     * The contents of the kind in the bin, the latest binned first: the screen
     * of the bin of the pages leaves them out, the module that owns them lists
     * them to offer `restore()`.
     *
     * @return list<StoredPage>
     *
     * @throws UnknownContentKindException when no active module declares the code
     */
    public function binned(string $code): array
    {
        return $this->pages->ofKind($this->kinds->get($code)->code(), inBin: true);
    }

    /**
     * Brings a content back from the bin, as it was: its drafts, versions and
     * publications were kept.
     *
     * @throws UnknownContentKindException  when no active module declares the code
     * @throws KindContentNotFoundException when there is no such content in the bin
     */
    public function restore(string $code, int $id): StoredPage
    {
        $kind = $this->kinds->get($code);
        $content = $this->contentOf($kind, $id, binned: true) ?? throw KindContentNotFoundException::for($code, $id);
        $author = $this->authorship->author();

        $this->transactions->run(function () use ($kind, $id, $author): void {
            $this->pages->restore([$id], $author);

            $this->transactions->afterCommit(function () use ($kind, $id): void {
                $this->httpCache->purge($kind->cacheTags($id));
                $this->activityLog->record('RESTORE', $id, \sprintf('%s restored from the bin', $kind->activityName()));
            });
        });

        return $this->read($content->id);
    }

    /**
     * The published document of a content in a language, as it is drawn; null
     * when it is not published in that language, or says nothing.
     *
     * @throws UnknownContentKindException when no active module declares the code
     */
    public function publishedHtml(string $code, int $id, string $locale): ?string
    {
        if (null === $this->contentOf($this->kinds->get($code), $id)) {
            return null;
        }

        $row = $this->contents->find($id, $locale);
        $html = null === $row || null === $row->publishedAt ? null : $row->publishedHtml;

        return null !== $html && '' !== trim($html) ? $html : null;
    }

    /**
     * Sends a content to the bin, where the purge of the bin deletes it once
     * its retention is over (`TrashPurger`). It is not on the screen of the
     * bin: the module that owns the contents is the one that brings one back.
     *
     * @throws UnknownContentKindException         when no active module declares the code
     * @throws KindContentNotFoundException        when there is no such content, or it is already in the bin
     * @throws KindContentDeletionRefusedException when the kind says its contents may not go to the bin
     */
    public function moveToBin(string $code, int $id): void
    {
        $kind = $this->kinds->get($code);

        if (null === $this->contentOf($kind, $id)) {
            throw KindContentNotFoundException::for($code, $id);
        }

        $refusal = $kind->deletionRefusal();

        if (null !== $refusal) {
            throw new KindContentDeletionRefusedException($refusal, $code, $id);
        }

        $author = $this->authorship->author();

        $this->transactions->run(function () use ($kind, $id, $author): void {
            $this->pages->moveToBin([$id], $author);

            $this->transactions->afterCommit(function () use ($kind, $id): void {
                $this->httpCache->purge($kind->cacheTags($id));
                $this->activityLog->record('DELETE', $id, \sprintf('%s moved to the bin', $kind->activityName()));
            });
        });
    }

    /**
     * Turns an ordinary page into a content of the kind, in place: same id,
     * same texts, drafts, versions, translations and publications. What made
     * it a page of the site goes: its place in the tree, its addresses (and
     * every redirection that leads to one of them, whatever the view of the
     * redirecting address), its lines of the search and its entries of
     * the menus; what hung under an entry of a menu is hung under the parent
     * of that entry, and its publication dates are cleared.
     *
     * A page holding a published version that is offline on the site (hidden,
     * or outside its publication window) is refused: the version would come
     * out published as a content. So is a page the site points at by its
     * settings or by a form.
     *
     * @throws UnknownContentKindException  when no active module declares the code
     * @throws PageCannotBeAdoptedException when the page is a model, already a content of a kind, in the bin, offline with a published version, the home page, the page shown for a missing address or for maintenance, the privacy policy of a form, or has pages under it
     */
    public function adopt(int $id, string $code): StoredPage
    {
        $kind = $this->kinds->get($code);
        $page = $this->pages->find($id) ?? throw new \InvalidArgumentException(\sprintf('CMS page #%d does not exist.', $id));

        if (0 !== $page->model) {
            throw PageCannotBeAdoptedException::notAnOrdinaryPage($id);
        }

        if (null !== $page->deletedAt) {
            throw PageCannotBeAdoptedException::inTheBin($id);
        }

        if (!$page->isLive(new \DateTimeImmutable()) && [] !== $this->contents->publishedLocales($id)) {
            throw PageCannotBeAdoptedException::offlineWithAPublishedVersion($id);
        }

        if ($id === $this->settings->homePageId()) {
            throw PageCannotBeAdoptedException::isTheHomePage($id);
        }

        if ($id === $this->settings->notFoundPageId()) {
            throw PageCannotBeAdoptedException::isTheNotFoundPage($id);
        }

        if ($id === $this->settings->maintenancePageId()) {
            throw PageCannotBeAdoptedException::isTheMaintenancePage($id);
        }

        if ($this->forms->privacyPolicyCites($id)) {
            throw PageCannotBeAdoptedException::isAPrivacyPolicy($id);
        }

        if ([] !== $this->pages->childrenOf([$id])) {
            throw PageCannotBeAdoptedException::hasChildren($id);
        }

        $author = $this->authorship->author();

        $this->transactions->run(function () use ($page, $kind, $id, $author): void {
            $this->pages->overwrite($id, new NewPage(
                parent: 0,
                position: 0,
                visible: 0,
                pageType: $page->pageType,
                model: ContentKinds::MODEL,
                contentKind: $kind->code(),
                titleBand: $page->titleBand,
                fields: $page->fields,
                imageId: $page->imageId,
                tagId: $page->tagId,
            ), $author);

            $removed = $this->addresses->removeOfPages([$id]);
            $this->search->remove($id);
            $menuEntries = $this->menuRows->deleteEntriesPointingAt(MenuTargetType::Page->value, $id);

            $this->transactions->afterCommit(function () use ($kind, $id, $removed, $menuEntries): void {
                $this->invalidator->presenceChanged($id);

                if ($menuEntries > 0) {
                    $this->menuCache->invalidate();
                    $this->httpCache->purge([CacheTags::MENUS]);
                }

                $this->httpCache->purge($kind->cacheTags($id));
                $this->activityLog->record('UPDATE', $id, \sprintf('CMS page #%d adopted as %s%s', $id, $kind->activityName(), $removed->logNote()));
            });
        });

        return $this->read($id);
    }

    /**
     * The hidden page of this kind with this id, out of the bin or, with `$binned`, in it.
     */
    private function contentOf(ContentKind $kind, int $id, bool $binned = false): ?StoredPage
    {
        $page = $this->pages->find($id);

        if (null === $page || ContentKinds::MODEL !== $page->model || $kind->code() !== $page->contentKind || $binned !== (null !== $page->deletedAt)) {
            return null;
        }

        return $page;
    }

    private function read(int $id): StoredPage
    {
        return $this->pages->find($id) ?? throw new \LogicException(\sprintf('CMS page #%d was written and is gone.', $id));
    }
}

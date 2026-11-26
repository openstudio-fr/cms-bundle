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

namespace OpenStudio\CmsBundle\Page\Storage;

/**
 * The storage of the pages: the rows of `cms_page` and of `cms_page_i18n`, their texts by language.
 *
 * Lot J1a holds the reads of one page that the public site makes. The rows are read from the table, never from an
 * object an earlier write left in memory, and handed over immutable. A page in the bin is read like any other: what
 * is online is StoredPage::isLive(). The public lists, the sitemap and the scheduled dates are read here too (lot J1b);
 * the writes and the lists of the back-office come with the next lots.
 */
interface PageRows
{
    public function find(int $id): ?StoredPage;

    /**
     * Several pages in one read, by id, the bin and the models included. An id the table does not hold is left out.
     * The order is the one of the ids, ascending; with a language, the title in that language comes first, as the
     * collation of the column orders it (a page without a title first), then the id: one read either way.
     *
     * @param list<int> $ids
     *
     * @return array<int, StoredPage> by id, in the order above
     */
    public function findMany(array $ids, ?string $orderedByTitleIn = null): array;

    /**
     * The title of each of these pages in a language, in one read: null for a page that holds no row of texts in it,
     * or a null title. An id the table does not hold is left out. No other language answers for a missing one; the
     * caller names such a page as it sees fit. The order is the one of the ids, ascending.
     *
     * @param list<int> $ids
     *
     * @return array<int, string|null>
     */
    public function titlesIn(array $ids, string $locale): array;

    /**
     * The texts of the page in a language; nulls when the page has no row in it, whatever the other languages hold,
     * and for a page that does not exist.
     */
    public function textsIn(int $id, string $locale): StoredPageTexts;

    /**
     * The texts of these pages in every language they hold a row in, by page id then language (a language with no row is
     * absent, a page that does not exist is absent): one read for any number of pages, the order of the languages being
     * the one the column sorts them, whatever the table holds.
     *
     * @param list<int> $ids
     *
     * @return array<int, array<string, StoredPageTexts>>
     */
    public function textsOfPages(array $ids): array;

    /**
     * The pages out of the bin (the models of the types and the hidden pages of a kind included) in the order of the
     * tree: by parent, then position, then id.
     *
     * @return list<StoredPage>
     */
    public function inTreeOrder(): array;

    /**
     * The pages out of the bin whose image is one of these, as page id => image id, by page id; an empty list asks
     * nothing.
     *
     * @param list<int> $imageIds
     *
     * @return array<int, int>
     */
    public function showing(array $imageIds): array;

    /**
     * The pages of the public lists, in a language, by page id: out of the bin, visible, ordinary (`model` 0), with a
     * publication date and a published HTML in the language, and matching the filter. The window of publication is
     * not applied (StoredPage::isLive() does, at the instant the caller chooses). A page without a row of texts in the
     * language is listed with null texts.
     *
     * @return list<ListedPage>
     */
    public function publishedListing(string $locale, PageListingFilter $filter = new PageListingFilter()): array;

    /**
     * The ids of the pages whose parent is one of these, by id: one read for a whole level. The bin is included, unless
     * `$inBin` is false.
     *
     * @param list<int> $parents
     *
     * @return list<int>
     */
    public function childrenOf(array $parents, bool $inBin = true): array;

    /**
     * What the sitemap lists: every language, among those given, in which an ordinary page, visible and out of the
     * bin, is published and not marked `noindex`, by page id then language. The dates of the page come with the row.
     *
     * @param list<string> $locales
     *
     * @return list<IndexablePageLocale>
     */
    public function indexableLocales(array $locales): array;

    /**
     * The next publication date and the next removal date strictly after this moment, among the pages visible, out of
     * the bin and ordinary; null for each when none is planned.
     */
    public function nextScheduledDates(\DateTimeInterface $after): NextScheduledDates;

    /**
     * How many pages the table holds, the bin and the models included.
     */
    public function count(): int;

    /**
     * The pages of a parent that a visitor could be served as pages (out of the bin, `model` 0), in the order of the
     * tree: by position, then by id.
     *
     * @return list<StoredPage>
     */
    public function ordinaryChildrenOf(int $parent): array;

    /**
     * The pages that went to the bin strictly before this moment, the oldest first, then by id.
     *
     * @return list<StoredPage>
     */
    public function binnedBefore(\DateTimeInterface $cutoff): array;

    /**
     * The ids of the models of a page type (`model` 1), the bin included, by id.
     *
     * @return list<int>
     */
    public function modelsOf(string $pageType): array;

    /**
     * The ids of the pages out of the bin (the models of a type and the hidden contents of a kind included), by id.
     * `$only` keeps those ids (empty: every page), `$model` those whose `model` is this value, `$exceptModel` those
     * whose `model` is not.
     *
     * @param list<int> $only
     *
     * @return list<int>
     */
    public function idsOutOfTheBin(array $only = [], ?int $model = null, ?int $exceptModel = null): array;

    /**
     * The hidden pages of a kind (`model` 2 and this `content_kind`): those out of the bin by id, or, with `$inBin`,
     * those in the bin, the latest binned first, then the highest id first.
     *
     * @return list<StoredPage>
     */
    public function ofKind(string $kind, bool $inBin = false): array;

    /**
     * Adds a page and gives its id. Both dates are the clock of the core; the author of the change is the author of
     * the creation. A tag that does not exist is refused by the key, and nothing is written.
     */
    public function create(NewPage $page): int;

    /**
     * Sets the settings of a page, as given, and moves `updated_at`. Nothing else of the page changes, its position,
     * its model and its kind included. A tag that does not exist is refused by the key, and the page is left as it was.
     */
    public function saveSettings(int $id, PageSettings $settings): void;

    /**
     * Rewrites every column the values of a new page carry (parent, position, visibility, type, model, kind, band,
     * fields, image, tag, window) and puts the author and `updated_at` on the page; the bin, the creation and the texts
     * are not touched. What an import does to a page it replaces, and what turns a page into a content of a kind.
     * A tag that does not exist is refused by the key, and the page is left as it was.
     */
    public function overwrite(int $id, NewPage $values, ?int $changedBy): void;

    /**
     * Sets the values of the fields of the page (the JSON text of `fields`) and nothing else of it, then puts the
     * author and `updated_at` on it.
     */
    public function writeFields(int $id, ?string $fields, ?int $changedBy): void;

    /**
     * Replaces what the page holds in this language with these texts (the row is added when there is none) and puts
     * the author and `updated_at` on the page. The other languages are not touched.
     */
    public function writeTexts(int $id, StoredPageTexts $texts, ?int $changedBy): void;

    /**
     * Stores the segment of the address of a page in this language and nothing else of it: the other columns of the
     * language are kept (a row is added, with the defaults of the table, when there is none), the dates of the page
     * are not moved.
     */
    public function writeSlug(int $id, string $locale, string $slug): void;

    /**
     * Puts each page under its parent at its position, and nothing else of it; `updated_at` and the author move for
     * the pages given, never for the others.
     *
     * @param list<PagePlace> $places
     */
    public function arrange(array $places, ?int $changedBy): void;

    /**
     * Puts the pages online or takes them off (`visible`).
     *
     * @param list<int> $ids
     */
    public function setVisibility(array $ids, bool $visible, ?int $changedBy): void;

    /**
     * Gives the pages this tag, or none. A tag that does not exist is refused by the key, and no page is changed.
     *
     * @param list<int> $ids
     */
    public function setTag(array $ids, ?int $tagId, ?int $changedBy): void;

    /**
     * Sends the pages to the bin, all at the same instant (`deleted_at`).
     *
     * @param list<int> $ids
     */
    public function moveToBin(array $ids, ?int $changedBy): void;

    /**
     * Takes the pages out of the bin.
     *
     * @param list<int> $ids
     */
    public function restore(array $ids, ?int $changedBy): void;

    /**
     * Deletes the pages for good. Their texts go with them, and what the tables below hold by a key to the page
     * (contents, revisions, search rows, documents).
     *
     * @param list<int> $ids
     */
    public function purge(array $ids): void;

    /**
     * Puts the author on the pages, and nothing else: neither the dates of the page nor its other columns move.
     *
     * @param list<int> $ids
     */
    public function signAs(array $ids, ?int $changedBy): void;
}

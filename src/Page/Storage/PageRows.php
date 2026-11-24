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
     * The texts of the page in a language; nulls when the page has no row in it, whatever the other languages hold,
     * and for a page that does not exist.
     */
    public function textsIn(int $id, string $locale): StoredPageTexts;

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
     * The ids of the pages whose parent is one of these, the bin included, by id: one read for a whole level.
     *
     * @param list<int> $parents
     *
     * @return list<int>
     */
    public function childrenOf(array $parents): array;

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
}

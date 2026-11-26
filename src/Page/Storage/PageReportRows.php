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

use OpenStudio\CmsBundle\Partial\Catalogue\PickableItem;

/**
 * The reads of the reports of the back office over the pages and their content (lot J3e): which pages hold a
 * component, a sample sentence or an image nobody described, which translations are out of date, how much of the site
 * is online, and the pages a field offers. Every gesture is a read, whatever the number of pages: one statement for
 * the pages asked, never one per page.
 *
 * Texts searched are given as typed and looked for as the adapter stores them (four-byte characters spelled out on
 * Thelia, as they are on Symfony); the `%` and `_` of a text searched are the characters themselves, never wildcards.
 * Every order is the one of the columns, ties settled by the page, then the language.
 */
interface PageReportRows
{
    /**
     * The documents, in every language, of the pages out of the bin (the models of the types included) where the draft
     * or the published document holds the text, by page then language. A document that is null does not hold it.
     *
     * @return list<PageContentDocuments>
     */
    public function documentsHolding(string $text): array;

    /**
     * The content, every column, of the pages out of the bin (the models of the types included), in every language, by
     * page then language: the order the rows are given in is guaranteed, not the one the table happens to hold.
     *
     * @return list<StoredPageContent>
     */
    public function contentsOutOfTheBin(): array;

    /**
     * The documents, in every language, of every page out of the bin (the models of the types included), by page then
     * language.
     *
     * @return list<PageContentDocuments>
     */
    public function documents(): array;

    /**
     * The published HTML of the pages out of the bin, in the languages they have a publication date in, where the HTML
     * holds any of these words, by page then language. A row whose HTML is null holds none.
     *
     * @param list<string> $words
     *
     * @return list<PublishedPageHtml>
     */
    public function publishedHtmlHolding(array $words): array;

    /**
     * The published HTML, in each language, of the pages a visitor reaches at this instant (visible, out of the bin,
     * inside the publication window, no model) whose HTML holds an image or a link tag, by page then language: `$limit`
     * rows from the row `$offset`.
     *
     * @return list<PublishedPageHtml>
     */
    public function publishedHtmlWithImagesOrLinks(\DateTimeInterface $now, int $offset, int $limit): array;

    /**
     * The translated rows (a language they were written from and a fingerprint) of the live ordinary pages whose
     * source language holds a draft document, with that draft and the header of the source language. Narrowed to a
     * language and to pages when given; the order is the one of the pages, then the languages.
     *
     * @param list<int>|null $pageIds
     *
     * @return list<TranslatedPageContent>
     */
    public function translatedWithSource(?string $locale, ?array $pageIds): array;

    /** How many live ordinary pages have a publication date in at least one language. */
    public function publishedPageCount(): int;

    /**
     * How many live ordinary pages have a publication date in each language: a language with none is absent.
     *
     * @return array<string, int> by locale
     */
    public function publishedCountsByLocale(): array;

    /**
     * The live ordinary pages written last (the date of the row of the page, not of its content), the last first, then
     * the highest id, with their title in the language.
     *
     * @return list<ChangedPage>
     */
    public function lastChanged(string $locale, int $limit): array;

    /**
     * The pages out of the bin (the models of the types left out) whose title in the language, or the title of a page
     * above them, holds the text, in the order of the tree, the first `$limit`. A page with no title in the language is
     * named by one it has in another. The pages of `$leftOut` are not offered.
     *
     * @param list<int> $leftOut
     *
     * @return list<PickableItem>
     */
    public function pickable(string $text, string $locale, array $leftOut, int $limit): array;

    /**
     * How many pages `pickable()` matches before it is cut.
     *
     * @param list<int> $leftOut
     */
    public function countPickable(string $text, string $locale, array $leftOut): int;

    /**
     * The page, in the bin or not, offline or not, the models of the types left out; null when there is none.
     */
    public function pickablePage(int $id, string $locale): ?PickableItem;
}

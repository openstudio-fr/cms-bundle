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
 * The pages as the back-office list reads them (lot J3c). Every gesture is one read whatever the number of pages it
 * names, and every order is the database's: the title by the collation of the column, then the id.
 */
interface PageListRows
{
    /**
     * The live pages (out of the bin, no model) whose parent is one of `$parents`, with their title in the language,
     * by parent, then position, then id. A parent with no page under it is absent from the result.
     *
     * @param list<int> $parents 0 is the root of the site
     *
     * @return array<int, list<AdminListedPage>> by parent
     */
    public function tree(string $locale, array $parents): array;

    /**
     * One page of the live pages that match the criteria, in the order the criteria asks.
     *
     * @return list<AdminListedPage>
     */
    public function matching(string $locale, PageListCriteria $criteria, int $offset, int $limit): array;

    /**
     * How many live pages match the criteria, whatever the page asked: the total behind `matching()`.
     */
    public function countMatching(string $locale, PageListCriteria $criteria): int;

    /**
     * The content rows of these pages in the language: a page with none is absent from the result.
     *
     * @param list<int> $ids
     *
     * @return array<int, StoredPageContent> by page id
     */
    public function contentsOf(array $ids, string $locale): array;

    /**
     * The title a page has in another language than the one listed, for the pages with none in it: the first
     * non-empty one by language code (leading and trailing spaces cut). A page with no title anywhere is absent.
     *
     * @param list<int> $ids
     *
     * @return array<int, string> by page id
     */
    public function titlesInOtherLanguages(array $ids, string $locale): array;

    /**
     * The pages above, level by level: the given pages and the parents of each, until the root of the site or a
     * page already read. The bin is part of the chain. One read per level.
     *
     * @param list<int> $ids
     *
     * @return array<int, array{parent: int, title: string|null}> by page id; the title in the language, null when there is none
     */
    public function ancestorTitles(array $ids, string $locale): array;
}

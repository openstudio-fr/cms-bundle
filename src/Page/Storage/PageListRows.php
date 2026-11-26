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
 * The pages as the back-office list reads them (lots J3c and J3d). Every gesture is one read whatever the number of
 * pages it names, every count is the database's, and every order is the database's: the title or the name by the
 * collation of the column, then the id.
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

    /**
     * The ordinary pages in the bin with their title in the language, the last binned first (then the highest id).
     * A model, and a content a module declared (binned by that module and brought back by it), is never in it. A
     * search keeps the pages whose title in the language holds it.
     *
     * @return list<AdminListedPage>
     */
    public function binned(string $locale, string $search = ''): array;

    /**
     * How many ordinary pages are in the bin: neither a model nor a content of a kind.
     */
    public function countInTrash(): int;

    /**
     * How many ordinary pages are out of the bin.
     */
    public function countLive(): int;

    /**
     * How many live ordinary pages are in each state in the language, the whole site counted, the five states in one
     * read. The state is decided at `$now`, to the second (`StoredTime`), by the conditions of `PageStatusSql`.
     *
     * @return array<string, int> by the value of the state, every state present
     */
    public function statusCounts(string $locale, \DateTimeInterface $now): array;

    /**
     * How many live ordinary pages sit directly under each page, by parent (0 is the root of the site): a parent with
     * none is absent.
     *
     * @return array<int, int>
     */
    public function childCounts(): array;

    /**
     * The administrators who changed a live ordinary page last, by id, with the name the host gives them, or null when
     * the account is gone: the accounts by name (no case, no accent), then the ones gone, each by id.
     *
     * @return array<int, string|null>
     */
    public function authors(): array;

    /**
     * Every page carrying the tag, the bin and the models included, by parent, then position, then id.
     *
     * @return list<int>
     */
    public function idsOfTag(int $tagId): array;

    /**
     * The pages of the type, the bin included and the models left out, by id.
     *
     * @return list<int>
     */
    public function idsOfType(string $code): array;

    /**
     * How many pages carry each tag that is carried, the bin and the models included.
     *
     * @return array<int, int> by tag id
     */
    public function countsByTag(): array;

    /**
     * How many pages each type has, the bin included and the models left out.
     *
     * @return array<string, int> by code
     */
    public function countsByType(): array;

    /**
     * The model of each type that has one out of the bin: the lowest id when a type has several.
     *
     * @return array<string, int> by code
     */
    public function modelIdsByType(): array;
}

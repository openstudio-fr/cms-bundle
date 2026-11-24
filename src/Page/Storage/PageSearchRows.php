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
 * The search of the site over `cms_page_search`: the plain text of a page extracted when it was published, one row
 * per page and language, with a FULLTEXT index on the text.
 *
 * The row is written at publication (lot J2b1) and kept when the page is unpublished: the search itself leaves a page that
 * is not published in the language out. A row is searchable once the transaction that wrote it
 * has committed (InnoDB): the contract plays outside the transaction of the suite.
 */
interface PageSearchRows
{
    /**
     * The pages that answer a boolean-mode expression in a language, best score first, then by title, one slice.
     *
     * Only pages a visitor is served come back: out of the bin, visible, ordinary, inside their window at `$now` (the
     * rule of StoredPage::liveAt(): a publication date reached counts, a removal date reached does not), published in
     * the language, and not marked `noindex` in it. The total counts every answer, not the slice.
     *
     * The expression is read as the engine reads it (`+word +prefix*`); the adapter writes it the way the text is
     * stored.
     */
    public function search(string $expression, string $locale, \DateTimeInterface $now, int $limit, int $offset): PageSearchHits;

    /**
     * Writes the text of the page in a language: one row per page and language, replaced when it exists. A page that
     * does not exist is refused (an exception, nothing written). Called inside the unit of work of the publication.
     */
    public function index(int $pageId, string $locale, string $text): void;

    /** Removes the rows of the page, in every language; nothing when it has none. */
    public function remove(int $pageId): void;

    /** The text held for the page in the language; null when there is no row. */
    public function textOf(int $pageId, string $locale): ?string;
}

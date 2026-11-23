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
 * is online is StoredPage::isLive(). The writes and the lists come with the next lots.
 */
interface PageRows
{
    public function find(int $id): ?StoredPage;

    /**
     * The texts of the page in a language; nulls when the page has no row in it, whatever the other languages hold,
     * and for a page that does not exist.
     */
    public function textsIn(int $id, string $locale): StoredPageTexts;
}

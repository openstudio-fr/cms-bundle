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
 * The storage of the content of the pages: the rows of `cms_page_content`, one per page and language. The locales a
 * page exists in are these rows, not its translation rows.
 *
 * Lot J1a holds the reads the public site makes. The writes come with lot J2.
 */
interface PageContentRows
{
    public function find(int $pageId, string $locale): ?StoredPageContent;

    /** Whether the language has a publication date and a published HTML, the HTML itself left unread. */
    public function isPublished(int $pageId, string $locale): bool;

    /**
     * The languages the page is published in (a publication date), in the order the column sorts them. A published
     * HTML that is null still counts: the date is what says it.
     *
     * @return list<string>
     */
    public function publishedLocales(int $pageId): array;

    /**
     * The published HTML, in a language, of the first page (lowest id) of this model and kind that is out of the bin
     * and has a publication date in it: what the header zone draws. Null when there is none, or its HTML is null.
     */
    public function publishedHtmlOfKind(string $locale, int $model, string $kind): ?string;
}

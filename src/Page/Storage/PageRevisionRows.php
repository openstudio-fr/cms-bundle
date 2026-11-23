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

use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\Revision;

/**
 * The versions kept of the pages, in `cms_page_revision`: one snapshot per publication (no label) and the drafts
 * a generation replaced (the label "draft"), per page and language. Every gesture names the page and the language,
 * so a revision of one is never reached through another.
 *
 * The document, the HTML and the provenance are the strings given, never decoded. A revision goes with its page.
 */
interface PageRevisionRows
{
    /**
     * Stores a snapshot; the dates are those of the clock of the core.
     */
    public function add(int $pageId, string $locale, ContentSnapshot $snapshot, ?string $label, ?int $createdBy): void;

    /**
     * The revisions of the page in the language with this label (null: the publications, never the drafts),
     * the latest first by creation date, then by id; `$offset` skips that many, `$limit` null gives all.
     *
     * @return list<Revision>
     */
    public function revisions(int $pageId, string $locale, ?string $label, int $offset = 0, ?int $limit = null): array;

    /**
     * One revision of the page, the language and the label; null when the id belongs to another page, language
     * or label, or to none.
     */
    public function find(int $pageId, string $locale, ?string $label, int $revisionId): ?Revision;

    /**
     * Removes one revision of the page and the language; the id of another page or language changes nothing.
     */
    public function remove(int $pageId, string $locale, int $revisionId): void;
}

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

namespace OpenStudio\CmsBundle\Catalogue\Storage;

use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\Revision;

/**
 * The versions kept of the documents of catalogue items, in `cms_item_revision`: one snapshot per publication (no
 * label) and the drafts a generation replaced (the label "draft"), per item and language. Only the Thelia adapter
 * implements it (the table stays with the Thelia host, decided on 2026-11-16). No key ties a revision to its item:
 * the code that forgets an item removes them with `removeOfItem()`.
 *
 * Every gesture names the key (family, id, language), so a revision of one is never reached through another. The
 * document, the HTML and the provenance are the strings given, never decoded; a revision reads back as the `Revision`
 * of the core.
 */
interface ItemRevisionRows
{
    /** Stores a snapshot; the dates are those of the clock of the core. */
    public function add(ContentKey $key, ContentSnapshot $snapshot, ?string $label, ?int $createdBy): void;

    /**
     * The revisions of the key with this label (null: the publications, never the drafts), the latest first by
     * creation date, then by id; `$offset` skips that many, `$limit` null gives all.
     *
     * @return list<Revision>
     */
    public function revisions(ContentKey $key, ?string $label, int $offset = 0, ?int $limit = null): array;

    /** One revision of the key and the label; null when the id belongs to another key or label, or to none. */
    public function find(ContentKey $key, ?string $label, int $revisionId): ?Revision;

    /** Removes one revision of the key; the id of another key changes nothing. */
    public function remove(ContentKey $key, int $revisionId): void;

    /** Removes the revisions of an item in every language. */
    public function removeOfItem(string $itemType, int $itemId): void;
}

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
use OpenStudio\CmsBundle\Content\Editing\StaleDraftException;

/**
 * The documents of the catalogue items, in `cms_item_content`: one row per item (type and id) and language, created
 * by the first write of a draft. The table stays with the Thelia host (decided on 2026-11-16), and the core reaches it
 * through this interface; a Symfony host has no items (`NoItemContentRows`).
 *
 * The key is the family of the item (`product`, `category`, `content`, `folder`, `dealer`), its id and the language.
 * Every gesture names it, so a row of one key is never reached through another. The strings are stored as given,
 * never decoded. Dates come from the clock of the core, to the second.
 *
 * A gesture on a key that holds no row writes nothing, except `saveDraft()`, `publish()` and `overwrite()`, which
 * create it.
 */
interface ItemContentRows
{
    public function find(ContentKey $key): ?StoredItemContent;

    /**
     * The draft document of the item in every language it has a row in; null for a row that holds no draft.
     *
     * @return array<string, string|null>
     */
    public function draftsByLocale(string $itemType, int $itemId): array;

    /** Whether the item has a row in any language. */
    public function held(string $itemType, int $itemId): bool;

    /**
     * Every row, every column, by type, then id, then language: the order is guaranteed.
     *
     * @return list<StoredItemContent>
     */
    public function all(): array;

    /**
     * The documents of every row, by type, then id, then language.
     *
     * @return list<ItemDocuments>
     */
    public function documents(): array;

    /**
     * The rows whose draft or published document holds this text, by type, then id, then language. The text is
     * compared as the column compares text, and a `%`, a `_` or a `\` in it is the character, never a pattern.
     *
     * @return list<ItemDocuments>
     */
    public function documentsHolding(string $text): array;

    /**
     * The keys of the rows that hold a published document, by type, then id, then language; `$locales` empty
     * means every language.
     *
     * @param list<string> $locales
     *
     * @return list<ContentKey>
     */
    public function withPublishedDocument(array $locales): array;

    /**
     * Locks the row of the id given for the unit of work in hand and reads the version of its draft: a second
     * writer waits for the first to commit, then reads the version it left. The id is the one `StoredItemContent`
     * carries, null for a row never saved (version 0, nothing to lock). The version is read in the storage, never
     * from a row read earlier, which may be older than the draft.
     *
     * @param int|null $readVersion the version the writer read; null writes whatever the draft holds
     *
     * @return int the version of the draft now, 0 for a row never saved
     *
     * @throws StaleDraftException when the version read is not the version of the draft
     */
    public function claimDraft(?int $rowId, ?int $readVersion): int;

    /**
     * Stores the draft at the version given, `updated_at` with it. A null provenance leaves the mark of the draft
     * as it is. Creates the row when the key holds none.
     */
    public function saveDraft(ContentKey $key, string $document, string $html, ?int $updatedBy, ?string $provenance, int $version): void;

    /** Replaces the mark of the draft, with none when null; `updated_at` moves only when the mark changes. */
    public function replaceDraftProvenance(ContentKey $key, ?string $provenance): void;

    /**
     * Puts this snapshot online: it becomes the published document, HTML and mark, and `published_at` and
     * `updated_at` take the same instant. The draft is left as it is. Creates the row when the key holds none.
     */
    public function publish(ContentKey $key, ContentSnapshot $snapshot): void;

    /** Replaces the published HTML alone: `updated_at` stays, as for any gesture that is not an edit. */
    public function rewritePublishedHtml(ContentKey $key, string $html): void;

    /** Ties the row to the language it was written from and the fingerprint of its words; `updated_at` stays. */
    public function followSource(ContentKey $key, string $locale, string $fingerprint): void;

    /**
     * Takes it offline: the published document, HTML, mark and date go, the draft stays. `updated_at` moves only
     * when something was online.
     */
    public function takeOffline(ContentKey $key): void;

    /**
     * Replaces the draft and the published side with what an import carries and dates the row by `updatedAt`.
     * A row held moves its draft version by one and keeps what the import does not carry (the author of the draft,
     * the language followed); a new row starts at version 0 and is created now. Creates the row when the key holds none.
     */
    public function overwrite(ContentKey $key, ImportedItemContent $content): void;

    /** Removes the rows of an item in every language. */
    public function removeOfItem(string $itemType, int $itemId): void;
}

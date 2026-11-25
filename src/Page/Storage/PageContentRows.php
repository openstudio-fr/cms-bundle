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
use OpenStudio\CmsBundle\Content\Editing\StaleDraftException;

/**
 * The storage of the content of the pages: the rows of `cms_page_content`, one per page and language. The locales a
 * page exists in are these rows, not its translation rows.
 *
 * The reads of the public site came with lot J1a, the writes of the editor with lot J2b1. A gesture opens no unit of
 * work of its own (the services open it with `Storage/Transactions::run()`), and every date is stamped from the clock
 * of the core: `created_at` and `updated_at` when the row is created, `updated_at` when a draft is written, a
 * publication writes `published_at` and `updated_at` from ONE reading of the clock. A gesture on a row that does not
 * exist writes nothing, unless it says that it creates the row.
 */
interface PageContentRows
{
    public function find(int $pageId, string $locale): ?StoredPageContent;

    /** Whether the language has a publication date and a published HTML, the HTML itself left unread. */
    public function isPublished(int $pageId, string $locale): bool;

    /**
     * Which of these pages hold a publication date in this language, in one read, ascending. Whether the published
     * HTML is there is not asked (isPublished() does).
     *
     * @param list<int> $pageIds
     *
     * @return list<int>
     */
    public function publishedAmong(array $pageIds, string $locale): array;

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

    /**
     * The languages the page holds a row in, in the order the rows were created.
     *
     * @return list<string>
     */
    public function locales(int $pageId): array;

    /**
     * The languages the page holds a draft document in (a row that holds none is left out), in the order the rows were
     * created; `$wanted` empty means every language.
     *
     * @param list<string> $wanted
     *
     * @return list<string>
     */
    public function localesWithDraft(int $pageId, array $wanted): array;

    /**
     * The languages the page holds a published document in, in the order the rows were created; `$wanted` empty means
     * every language.
     *
     * @param list<string> $wanted
     *
     * @return list<string>
     */
    public function localesWithPublishedDocument(int $pageId, array $wanted): array;

    /** Creates the row empty when the page holds none in this language, and leaves a row that exists as it is. */
    public function ensure(int $pageId, string $locale): void;

    /** Creates the row. Refused (an exception, nothing written) for a page that does not exist or a language it holds a row in. */
    public function create(NewPageContent $content): void;

    /**
     * Locks the row for the unit of work in progress and reads the version of its draft: 0 for a row never saved. The
     * lock holds until the unit ends, so that two writers of one draft are served one after the other.
     *
     * @param int|null $readVersion the version the writer read; null writes whatever the draft holds
     *
     * @throws StaleDraftException when the version read is not the version of the draft
     */
    public function claimDraft(int $pageId, string $locale, ?int $readVersion): int;

    /**
     * Stores the draft at the version given, `updated_at` with it. A null provenance leaves the mark of the draft as it
     * is. Creates the row when the page holds none in this language.
     */
    public function saveDraft(int $pageId, string $locale, string $document, string $html, ?int $updatedBy, ?string $provenance, int $version): void;

    /** Replaces the HTML of the draft alone: the document, the version and the author stay, `updated_at` moves. */
    public function rewriteDraftHtml(int $pageId, string $locale, string $html): void;

    /** Replaces the mark of the draft, with none when null; `updated_at` moves only when the mark changes. */
    public function replaceDraftProvenance(int $pageId, string $locale, ?string $provenance): void;

    /** Takes the mark off the draft and off what is online; `updated_at` moves only when a mark was there. */
    public function removeProvenance(int $pageId, string $locale): void;

    /**
     * Puts this snapshot online: it becomes the published document, HTML and mark, and `published_at` and `updated_at`
     * take the same instant. The draft is left as it is. Creates the row when the page holds none in this language.
     */
    public function publish(int $pageId, string $locale, ContentSnapshot $snapshot): void;

    /** Replaces the published HTML alone: `updated_at` stays, a rendering done again is not an edit. */
    public function rewritePublishedHtml(int $pageId, string $locale, string $html): void;

    /** Ties the row to the language it was written from and the fingerprint of its words; `updated_at` stays. */
    public function followSource(int $pageId, string $locale, string $sourceLocale, string $fingerprint): void;

    /**
     * Replaces the draft and the published side with what an import carries and dates the row by `updatedAt`. A row
     * held moves its draft version by one and keeps what the import does not carry (the author of the draft, the
     * language followed); a new row starts at version 0 and is created now. Creates the row when the page holds none in
     * this language; refused for a page that does not exist.
     */
    public function overwrite(int $pageId, string $locale, ImportedPageContent $content): void;

    /** Takes it offline: the published document, HTML, mark and date go, the draft stays. `updated_at` moves only when something was online. */
    public function takeOffline(int $pageId, string $locale): void;
}

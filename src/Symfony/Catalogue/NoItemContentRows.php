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

namespace OpenStudio\CmsBundle\Symfony\Catalogue;

use OpenStudio\CmsBundle\Catalogue\Storage\ImportedItemContent;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemContent;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;

/**
 * A Symfony host has no catalogue items, so no document is written for one: every read answers empty and every
 * write is a mistake of the caller, refused as such.
 */
final readonly class NoItemContentRows implements ItemContentRows
{
    public function find(ContentKey $key): ?StoredItemContent
    {
        return null;
    }

    public function draftsByLocale(string $itemType, int $itemId): array
    {
        return [];
    }

    public function held(string $itemType, int $itemId): bool
    {
        return false;
    }

    public function all(): array
    {
        return [];
    }

    public function documents(): array
    {
        return [];
    }

    public function documentsHolding(string $text): array
    {
        return [];
    }

    public function withPublishedDocument(array $locales): array
    {
        return [];
    }

    public function claimDraft(?int $rowId, ?int $readVersion): int
    {
        throw self::refused();
    }

    public function saveDraft(ContentKey $key, string $document, string $html, ?int $updatedBy, ?string $provenance, int $version): void
    {
        throw self::refused();
    }

    public function replaceDraftProvenance(ContentKey $key, ?string $provenance): void
    {
        throw self::refused();
    }

    public function publish(ContentKey $key, ContentSnapshot $snapshot): void
    {
        throw self::refused();
    }

    public function rewritePublishedHtml(ContentKey $key, string $html): void
    {
        throw self::refused();
    }

    public function followSource(ContentKey $key, string $locale, string $fingerprint): void
    {
        throw self::refused();
    }

    public function takeOffline(ContentKey $key): void
    {
        throw self::refused();
    }

    public function overwrite(ContentKey $key, ImportedItemContent $content): void
    {
        throw self::refused();
    }

    public function removeOfItem(string $itemType, int $itemId): void
    {
        throw self::refused();
    }

    private static function refused(): \LogicException
    {
        return new \LogicException('A Symfony host has no catalogue items: no document of an item is written.');
    }
}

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

use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemFields;
use OpenStudio\CmsBundle\Page\Field\WrittenFields;

/**
 * A Symfony application has no catalogue items, so no item follows a page template: every read answers empty. A
 * write names a type of item the host does not have: it is a mistake of the caller, not an operation to ignore.
 */
final readonly class NoItemTemplateRows implements ItemTemplateRows
{
    public function pageTypeOf(string $itemType, int $itemId): ?string
    {
        return null;
    }

    public function all(): array
    {
        return [];
    }

    public function countsByPageType(): array
    {
        return [];
    }

    public function assign(string $itemType, int $itemId, string $pageType): void
    {
        throw self::refused();
    }

    public function fieldsOf(string $itemType, int $itemId, string $locale): ?StoredItemFields
    {
        return null;
    }

    public function fieldLocales(string $itemType, int $itemId): array
    {
        return [];
    }

    public function saveDraftFields(string $itemType, int $itemId, string $locale, WrittenFields $fields): void
    {
        throw self::refused();
    }

    public function publishFields(string $itemType, int $itemId, string $locale): void
    {
        throw self::refused();
    }

    public function overwriteFields(string $itemType, int $itemId, string $locale, StoredItemFields $fields): void
    {
        throw self::refused();
    }

    public function removeOfItem(string $itemType, int $itemId): void
    {
        throw self::refused();
    }

    private static function refused(): \LogicException
    {
        return new \LogicException('A Symfony host has no catalogue items: no item follows a page template.');
    }
}

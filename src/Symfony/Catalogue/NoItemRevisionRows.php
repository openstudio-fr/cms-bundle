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

use OpenStudio\CmsBundle\Catalogue\Storage\ItemRevisionRows;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\Revision;

/**
 * A Symfony host has no catalogue items, so no version of their documents is kept: every read answers empty and
 * every write is a mistake of the caller, refused as such. The content editor of a page takes the repository of the
 * items (the languages a translation is written from), which reads none here.
 */
final readonly class NoItemRevisionRows implements ItemRevisionRows
{
    public function add(ContentKey $key, ContentSnapshot $snapshot, ?string $label, ?int $createdBy): void
    {
        throw self::refused();
    }

    public function revisions(ContentKey $key, ?string $label, int $offset = 0, ?int $limit = null): array
    {
        return [];
    }

    public function find(ContentKey $key, ?string $label, int $revisionId): ?Revision
    {
        return null;
    }

    public function remove(ContentKey $key, int $revisionId): void
    {
        throw self::refused();
    }

    public function removeOfItem(string $itemType, int $itemId): void
    {
        throw self::refused();
    }

    private static function refused(): \LogicException
    {
        return new \LogicException('A Symfony host has no catalogue items: no version of the document of an item is kept.');
    }
}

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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemTemplate;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The page template of each catalogue item, in memory, for the unit tests.
 */
final class InMemoryItemTemplateRows implements ItemTemplateRows
{
    /** @var array<string, array{link: StoredItemTemplate, dates: array{string, string}}> */
    private array $links = [];

    /**
     * @return array{string, string}|null
     */
    public function dates(string $itemType, int $itemId): ?array
    {
        return $this->links[self::key($itemType, $itemId)]['dates'] ?? null;
    }

    public function pageTypeOf(string $itemType, int $itemId): ?string
    {
        return ($this->links[self::key($itemType, $itemId)]['link'] ?? null)?->pageType;
    }

    public function all(): array
    {
        $links = array_column(array_values($this->links), 'link');
        usort($links, static fn (StoredItemTemplate $one, StoredItemTemplate $other): int => [$one->itemType, $one->itemId] <=> [$other->itemType, $other->itemId]);

        return $links;
    }

    public function countsByPageType(): array
    {
        $counts = array_count_values(array_map(static fn (StoredItemTemplate $link): string => $link->pageType, $this->all()));
        ksort($counts);

        return $counts;
    }

    public function assign(string $itemType, int $itemId, string $pageType): void
    {
        if ($pageType === $this->pageTypeOf($itemType, $itemId)) {
            return;
        }

        $now = StoredTime::now();
        $this->links[self::key($itemType, $itemId)] = [
            'link' => new StoredItemTemplate($itemType, $itemId, $pageType),
            'dates' => [$this->dates($itemType, $itemId)[0] ?? $now, $now],
        ];
    }

    public function removeOfItem(string $itemType, int $itemId): void
    {
        unset($this->links[self::key($itemType, $itemId)]);
    }

    private static function key(string $itemType, int $itemId): string
    {
        return $itemType.'-'.$itemId;
    }
}

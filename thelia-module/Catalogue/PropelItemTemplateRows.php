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

namespace TheliaCMS\Catalogue;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemTemplate;
use OpenStudio\CmsBundle\Storage\StoredTime;
use TheliaCMS\Model\CmsItemTemplate;
use TheliaCMS\Model\CmsItemTemplateQuery;
use TheliaCMS\Model\Map\CmsItemTemplateI18nTableMap;
use TheliaCMS\Model\Map\CmsItemTemplateTableMap;

/**
 * The page template of each catalogue item through the Propel model of `cms_item_template`. The dates are set here from
 * the clock of the core, never left to the timestampable behaviour.
 */
final readonly class PropelItemTemplateRows implements ItemTemplateRows
{
    public function pageTypeOf(string $itemType, int $itemId): ?string
    {
        return $this->query($itemType, $itemId)->findOne()?->getPageType();
    }

    public function all(): array
    {
        $links = [];

        foreach (CmsItemTemplateQuery::create()->orderByItemType()->orderByItemId()->find() as $row) {
            $links[] = new StoredItemTemplate((string) $row->getItemType(), (int) $row->getItemId(), (string) $row->getPageType());
        }

        return $links;
    }

    public function countsByPageType(): array
    {
        $counts = [];

        /** @var list<array{PageType: string, items: int|string}> $rows */
        $rows = CmsItemTemplateQuery::create()
            ->withColumn('COUNT(*)', 'items')
            ->groupByPageType()
            ->orderByPageType()
            ->select(['PageType', 'items'])
            ->find()
            ->toArray();

        foreach ($rows as $row) {
            $counts[$row['PageType']] = (int) $row['items'];
        }

        return $counts;
    }

    public function assign(string $itemType, int $itemId, string $pageType): void
    {
        $now = StoredTime::now();
        $row = $this->query($itemType, $itemId)->findOne()
            ?? (new CmsItemTemplate())->setItemType($itemType)->setItemId($itemId)->setCreatedAt($now);
        $row->setPageType($pageType);

        if (!$row->isModified()) {
            return;
        }

        try {
            $row->setUpdatedAt($now)->keepUpdateDateUnchanged()->save();
        } catch (\Throwable $throwable) {
            // The pooled instance holds what was refused: a later read of the request must see the table.
            CmsItemTemplateTableMap::removeInstanceFromPool($row);

            throw $throwable;
        }
    }

    public function removeOfItem(string $itemType, int $itemId): void
    {
        // The rows of the languages go by the key of the database.
        $this->query($itemType, $itemId)->delete();
        CmsItemTemplateTableMap::clearInstancePool();
        CmsItemTemplateI18nTableMap::clearInstancePool();
    }

    private function query(string $itemType, int $itemId): CmsItemTemplateQuery
    {
        return CmsItemTemplateQuery::create()->filterByItemType($itemType)->filterByItemId($itemId);
    }
}

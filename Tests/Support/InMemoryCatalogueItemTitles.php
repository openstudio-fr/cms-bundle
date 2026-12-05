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

use OpenStudio\CmsBundle\Catalogue\CatalogueItemTitles;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;

/**
 * The titles of the items of a shop kept in memory: the double of `CatalogueItemTitles`.
 */
final class InMemoryCatalogueItemTitles implements CatalogueItemTitles
{
    /** @var array<string, array<string, string>> the titles of each item by locale, by type and id */
    private array $items = [];

    /**
     * @param array<string, string> $titles by locale
     */
    public function withItem(CatalogueItemType $type, int $id, array $titles): self
    {
        $this->items[$type->value.'|'.$id] = $titles;

        return $this;
    }

    public function titleOf(CatalogueItemType $type, int $id, string $locale): ?string
    {
        $titles = $this->items[$type->value.'|'.$id] ?? null;

        return null === $titles ? null : ($titles[$locale] ?? '');
    }
}

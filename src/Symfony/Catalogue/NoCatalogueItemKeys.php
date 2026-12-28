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

use OpenStudio\CmsBundle\Catalogue\CatalogueItemKeys;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;

/**
 * A Symfony host has no shop: no item to name, and none to find.
 */
final readonly class NoCatalogueItemKeys implements CatalogueItemKeys
{
    public function keyOf(CatalogueItemType $type, int $id): array
    {
        return ['urls' => []];
    }

    public function find(CatalogueItemType $type, array $key): ?int
    {
        return null;
    }
}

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

use OpenStudio\CmsBundle\Catalogue\CatalogueRecords;

/**
 * A Symfony host has no shop: no product, category or folder exists, and a reference to one is a broken link.
 */
final readonly class NoCatalogueRecords implements CatalogueRecords
{
    public function existing(string $kind, array $ids): array
    {
        return [];
    }
}

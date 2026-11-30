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

use OpenStudio\CmsBundle\Catalogue\CatalogueItemTitles;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;

/**
 * A Symfony host has no catalogue: no item is held, so none has a title. Never reached while the item contents are
 * `NoItemContentRows`, which lists no item.
 */
final readonly class NoCatalogueItemTitles implements CatalogueItemTitles
{
    public function titleOf(CatalogueItemType $type, int $id, string $locale): ?string
    {
        return null;
    }
}

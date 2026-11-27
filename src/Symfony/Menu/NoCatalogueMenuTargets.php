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

namespace OpenStudio\CmsBundle\Symfony\Menu;

use OpenStudio\CmsBundle\Menu\CatalogueMenuTarget;
use OpenStudio\CmsBundle\Menu\CatalogueMenuTargets;
use OpenStudio\CmsBundle\Menu\MenuTargetType;

/**
 * A Symfony host has no shop: an entry pointing at a content, folder, category or product points at nothing.
 */
final readonly class NoCatalogueMenuTargets implements CatalogueMenuTargets
{
    public function find(MenuTargetType $type, int $id, string $locale): ?CatalogueMenuTarget
    {
        return null;
    }
}

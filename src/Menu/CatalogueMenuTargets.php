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

namespace OpenStudio\CmsBundle\Menu;

/**
 * The items of the catalogue (content, folder, category, product) a menu entry may point at.
 *
 * A host with no catalogue holds none of them: an entry that points at one reads as a target that is missing.
 */
interface CatalogueMenuTargets
{
    /**
     * The item in the language, or null when it does not exist (or the kind is not one of the catalogue).
     */
    public function find(MenuTargetType $type, int $id, string $locale): ?CatalogueMenuTarget;
}

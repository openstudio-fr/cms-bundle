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

namespace OpenStudio\CmsBundle\Catalogue;

/**
 * The name of an item of the shop in a language, for a screen that lists the items using something. A host with no
 * catalogue knows no item.
 */
interface CatalogueItemTitles
{
    /**
     * The title the item carries in the locale (an empty string when it has none there), null when the host holds no such item.
     */
    public function titleOf(CatalogueItemType $type, int $id, string $locale): ?string;
}

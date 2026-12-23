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
 * The types of catalogue items this host has today, in the order its screens list them: what a page template can be
 * said to apply to, besides pages.
 */
interface OfferedItemTypes
{
    /**
     * @return list<CatalogueItemType>
     */
    public function all(): array;
}

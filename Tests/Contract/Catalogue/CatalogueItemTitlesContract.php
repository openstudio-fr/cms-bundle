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

namespace OpenStudio\CmsBundle\Tests\Contract\Catalogue;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemTitles;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;

/**
 * The names of the items of a shop, which every host answers the same way: an item nobody holds has no title, whatever
 * its type, whatever the language. The host that has a catalogue adds `CatalogueItemTitlesOfAShopContract`.
 */
trait CatalogueItemTitlesContract
{
    abstract protected function titles(): CatalogueItemTitles;

    public function testAnItemNobodyHoldsHasNoTitleWhateverItsTypeAndItsLanguage(): void
    {
        foreach (CatalogueItemType::cases() as $type) {
            foreach (['fr_FR', 'en_US'] as $locale) {
                self::assertNull($this->titles()->titleOf($type, 2_000_000_000, $locale), $type->value.' in '.$locale);
            }
        }
    }
}

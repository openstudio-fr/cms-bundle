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

use OpenStudio\CmsBundle\Catalogue\CatalogueItemKeys;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;

/**
 * What every host answers about the keys of its items, whether it has a shop
 * or not: an item nobody holds has a key that names nothing, and a key that
 * names nothing, or is not one, finds nothing.
 */
trait CatalogueItemKeysContract
{
    abstract protected function catalogueItemKeys(): CatalogueItemKeys;

    public function testAnItemOfNoShopHasAKeyThatFindsNothing(): void
    {
        foreach (CatalogueItemType::cases() as $type) {
            $key = $this->catalogueItemKeys()->keyOf($type, 987654);

            self::assertSame(['urls' => []], $key, $type->value);
            self::assertNull($this->catalogueItemKeys()->find($type, $key), $type->value);
        }
    }

    public function testAKeyOfAnotherShopOrNotAKeyFindsNothing(): void
    {
        foreach (CatalogueItemType::cases() as $type) {
            self::assertNull($this->catalogueItemKeys()->find($type, ['reference' => 'REF-OF-NO-SHOP', 'slug' => 'of-no-shop', 'urls' => ['fr_FR' => 'of-no-shop.html']]), $type->value);
            self::assertNull($this->catalogueItemKeys()->find($type, ['reference' => 12, 'slug' => [], 'urls' => 'of-no-shop.html']), $type->value);
            self::assertNull($this->catalogueItemKeys()->find($type, []), $type->value);
        }
    }
}

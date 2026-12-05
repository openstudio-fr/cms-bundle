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
 * The names of the items of a shop in each language: the host that holds a catalogue (Thelia, and the double) plays it, a host
 * without one plays `CatalogueItemTitlesContract` only.
 */
trait CatalogueItemTitlesOfAShopContract
{
    abstract protected function titles(): CatalogueItemTitles;

    /**
     * Creates an item of the type the host holds, with these titles by locale, and gives its number.
     *
     * @param array<string, string> $titles
     */
    abstract protected function itemCalled(CatalogueItemType $type, array $titles): int;

    /** @return list<CatalogueItemType> the types this host keeps (a store of the dealers only where that module is active) */
    abstract protected function typesOfTheShop(): array;

    public function testAnItemIsNamedInTheLanguageAsked(): void
    {
        foreach ($this->typesOfTheShop() as $type) {
            $id = $this->itemCalled($type, ['fr_FR' => 'Titre '.$type->value, 'en_US' => 'Title '.$type->value]);

            self::assertSame('Titre '.$type->value, $this->titles()->titleOf($type, $id, 'fr_FR'), $type->value);
            self::assertSame('Title '.$type->value, $this->titles()->titleOf($type, $id, 'en_US'), $type->value);
        }
    }

    public function testTwoItemsOfAKindAreNotMistakenForOneAnother(): void
    {
        foreach ($this->typesOfTheShop() as $type) {
            $first = $this->itemCalled($type, ['fr_FR' => 'Premier '.$type->value]);
            $second = $this->itemCalled($type, ['fr_FR' => 'Second '.$type->value]);

            self::assertSame('Second '.$type->value, $this->titles()->titleOf($type, $second, 'fr_FR'));
            self::assertSame('Premier '.$type->value, $this->titles()->titleOf($type, $first, 'fr_FR'));
        }
    }

    public function testAnItemHeldWithNoTitleInTheLanguageIsNamedByAnEmptyString(): void
    {
        foreach ($this->typesOfTheShop() as $type) {
            $id = $this->itemCalled($type, ['fr_FR' => 'Seulement '.$type->value]);

            self::assertSame('', $this->titles()->titleOf($type, $id, 'en_US'), $type->value.': held, but not written in that language');
        }
    }

    public function testAnItemIsNotFoundUnderAnotherTypeThanItsOwn(): void
    {
        $types = $this->typesOfTheShop();

        foreach ($types as $type) {
            $id = $this->itemCalled($type, ['fr_FR' => 'Propre '.$type->value]);

            foreach ($types as $other) {
                if ($other !== $type) {
                    self::assertNotSame('Propre '.$type->value, $this->titles()->titleOf($other, $id, 'fr_FR'), $type->value.' read as '.$other->value);
                }
            }
        }
    }
}

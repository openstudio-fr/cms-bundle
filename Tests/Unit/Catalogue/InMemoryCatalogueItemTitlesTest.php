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

namespace OpenStudio\CmsBundle\Tests\Unit\Catalogue;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemTitles;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use PHPUnit\Framework\TestCase;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\CatalogueItemTitlesContract;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\CatalogueItemTitlesOfAShopContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryCatalogueItemTitles;

/**
 * The double the unit tests of the core use holds to the contract of the port, as the adapters do.
 */
final class InMemoryCatalogueItemTitlesTest extends TestCase
{
    use CatalogueItemTitlesContract;
    use CatalogueItemTitlesOfAShopContract;

    private InMemoryCatalogueItemTitles $titles;

    private int $last = 100;

    protected function setUp(): void
    {
        $this->titles = new InMemoryCatalogueItemTitles();
    }

    protected function titles(): CatalogueItemTitles
    {
        return $this->titles;
    }

    protected function itemCalled(CatalogueItemType $type, array $titles): int
    {
        $this->titles->withItem($type, ++$this->last, $titles);

        return $this->last;
    }

    protected function typesOfTheShop(): array
    {
        return CatalogueItemType::cases();
    }
}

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

namespace App\Tests\Catalogue;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemTitles;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoCatalogueItemTitles;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\CatalogueItemTitlesContract;

/**
 * A Symfony host has no catalogue: no item is held, so none has a title.
 */
final class NoCatalogueItemTitlesTest extends KernelTestCase
{
    use CatalogueItemTitlesContract;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    protected function titles(): CatalogueItemTitles
    {
        $titles = self::getContainer()->get('test.'.CatalogueItemTitles::class);
        self::assertInstanceOf(NoCatalogueItemTitles::class, $titles);

        return $titles;
    }
}

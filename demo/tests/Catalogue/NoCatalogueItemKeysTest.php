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

use OpenStudio\CmsBundle\Catalogue\CatalogueItemKeys;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoCatalogueItemKeys;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\CatalogueItemKeysContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A Symfony application sells nothing: the contents of the items of a file are left out of its import.
 */
final class NoCatalogueItemKeysTest extends KernelTestCase
{
    use CatalogueItemKeysContract;

    protected function catalogueItemKeys(): CatalogueItemKeys
    {
        $keys = self::getContainer()->get('test.'.CatalogueItemKeys::class);
        self::assertInstanceOf(NoCatalogueItemKeys::class, $keys);

        return $keys;
    }
}

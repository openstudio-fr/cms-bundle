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

use OpenStudio\CmsBundle\Catalogue\CatalogueRecords;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoCatalogueRecords;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\CatalogueRecordsContract;

/**
 * A Symfony application sells nothing: no product, category or folder exists, so a reference to one is a broken link.
 */
final class NoCatalogueRecordsTest extends KernelTestCase
{
    use CatalogueRecordsContract;

    protected function catalogueRecords(): CatalogueRecords
    {
        $records = self::getContainer()->get('test.'.CatalogueRecords::class);
        self::assertInstanceOf(NoCatalogueRecords::class, $records);

        return $records;
    }
}

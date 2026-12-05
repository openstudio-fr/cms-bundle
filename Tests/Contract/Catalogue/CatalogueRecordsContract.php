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

use OpenStudio\CmsBundle\Catalogue\CatalogueRecords;

/**
 * What every host answers about the records of a shop, whether it holds some or none: an id nobody holds, a kind
 * nobody knows and an empty list give nothing, and nothing is thrown.
 */
trait CatalogueRecordsContract
{
    abstract protected function catalogueRecords(): CatalogueRecords;

    public function testAnIdOfNoRecordIsNotFoundInAnyKind(): void
    {
        foreach ([CatalogueRecords::PRODUCT, CatalogueRecords::CATEGORY, CatalogueRecords::FOLDER] as $kind) {
            self::assertSame([], $this->catalogueRecords()->existing($kind, [987654, 987655]), $kind);
        }
    }

    public function testAKindOfNoRecordAndNoIdsGiveNothing(): void
    {
        self::assertSame([], $this->catalogueRecords()->existing('gadget', [1, 2]));
        self::assertSame([], $this->catalogueRecords()->existing('', [1]));
        self::assertSame([], $this->catalogueRecords()->existing(CatalogueRecords::PRODUCT, []));
    }
}

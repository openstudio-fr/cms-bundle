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

namespace App\Tests\ImportExport;

use OpenStudio\CmsBundle\Tests\Contract\ImportExport\ImportUnitOfWorkContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ImportUnitOfWorkTest extends KernelTestCase
{
    use ImportUnitOfWorkContract;
    use TransfersASymfonySite;

    protected function isAnAddress(string $address): bool
    {
        return [] !== $this->rowsOfTheSite(\sprintf("SELECT page_id FROM cms_address WHERE address = '%s'", $address));
    }
}

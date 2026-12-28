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

use OpenStudio\CmsBundle\Symfony\ImportExport\DbalImportedMediaRows;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use OpenStudio\CmsBundle\Tests\Contract\ImportExport\SiteArchiveContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SiteArchiveTest extends KernelTestCase
{
    use SiteArchiveContract;
    use TransfersASymfonySite;

    protected function tearDown(): void
    {
        $this->writeOnTheSite('DELETE FROM '.DbalImportedMediaRows::TABLE);

        parent::tearDown();
    }

    protected function mediaDirectory(): string
    {
        return (string) self::getContainer()->getParameter(SymfonyServices::MEDIA_DIRECTORY);
    }

    protected function forgetTheAddressesOf(int $pageId): void
    {
        $this->writeOnTheSite('DELETE FROM cms_address WHERE page_id = '.$pageId);
    }
}

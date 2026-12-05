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

namespace App\Tests\Generation;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Symfony\Generation\DbalGenerationLedger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Generation\GenerationHistoryContract;

/**
 * The history of the generations over the ledger of a Symfony application: rows of `cms_page_generation` through DBAL.
 */
final class GenerationHistoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use GenerationHistoryContract;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('DELETE FROM '.DbalGenerationLedger::TABLE);
    }

    protected function ledger(): GenerationLedger
    {
        $ledger = self::getContainer()->get('test.'.GenerationLedger::class);
        self::assertInstanceOf(DbalGenerationLedger::class, $ledger);

        return $ledger;
    }
}

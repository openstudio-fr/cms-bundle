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
use Doctrine\DBAL\Exception\DriverException;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Symfony\Generation\DbalGenerationLedger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Generation\GenerationLedgerContract;

/**
 * The ledger on a Symfony application: rows of `cms_page_generation` through DBAL.
 */
final class DbalGenerationLedgerTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use GenerationLedgerContract;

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

    /**
     * Only the refusal of the index is read as "already held": any other
     * failure of the write is a fault and reaches the caller.
     */
    public function testAWriteRefusedForAnotherReasonIsNotReadAsAHeldTarget(): void
    {
        $this->expectException(DriverException::class);

        $this->ledger()->claim(new LedgerValues('page', random_int(1000000, 1900000000), 'a-locale-too-long', 'brief', 'running', costUsd: '0.000000'));
    }
}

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

namespace App\Tests\Content;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentRows;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Symfony\Content\DbalComponentRows;
use OpenStudio\CmsBundle\Symfony\Generation\DbalGenerationLedger;
use OpenStudio\CmsBundle\Tests\Contract\Content\ComponentRowsContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The components on a Symfony application: rows of `cms_component` through
 * DBAL, the key of `generation_id` to the ledger held by the database.
 */
final class DbalComponentRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use ComponentRowsContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalComponentRows::TABLE);
        $this->connection()->executeStatement('DELETE FROM '.DbalGenerationLedger::TABLE);
    }

    protected function componentRows(): ComponentRows
    {
        $rows = self::getContainer()->get('test.'.ComponentRows::class);
        self::assertInstanceOf(DbalComponentRows::class, $rows);

        return $rows;
    }

    protected function aGeneration(): int
    {
        $ledger = self::getContainer()->get('test.'.GenerationLedger::class);
        self::assertInstanceOf(GenerationLedger::class, $ledger);

        return $ledger->add(new LedgerValues('page', 1, 'fr_FR', 'brief', 'done'));
    }

    protected function dropGeneration(int $id): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalGenerationLedger::TABLE.' WHERE id = ?', [$id]);
    }

    protected function storedComponentDates(int $id): array
    {
        $row = $this->connection()->fetchNumeric('SELECT created_at, updated_at FROM '.DbalComponentRows::TABLE.' WHERE id = ?', [$id]);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

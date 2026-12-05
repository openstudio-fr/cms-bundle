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

namespace App\Tests\Script;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Symfony\Script\DbalScriptRows;
use OpenStudio\CmsBundle\Tests\Contract\Script\ScriptRowsContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The snippets on a Symfony application: rows of `cms_script` through DBAL.
 */
final class DbalScriptRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use ScriptRowsContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalScriptRows::TABLE);
    }

    protected function scriptRows(): ScriptRows
    {
        $rows = self::getContainer()->get('test.'.ScriptRows::class);
        self::assertInstanceOf(DbalScriptRows::class, $rows);

        return $rows;
    }

    protected function storedScriptDates(int $id): array
    {
        $row = $this->connection()->fetchNumeric('SELECT created_at, updated_at FROM '.DbalScriptRows::TABLE.' WHERE id = ?', [$id]);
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

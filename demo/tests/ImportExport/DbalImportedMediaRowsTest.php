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

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\ImportExport\Storage\ImportedMediaRows;
use OpenStudio\CmsBundle\Symfony\ImportExport\DbalImportedMediaRows;
use OpenStudio\CmsBundle\Tests\Contract\ImportExport\ImportedMediaRowsContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class DbalImportedMediaRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use ImportedMediaRowsContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalImportedMediaRows::TABLE);
    }

    protected function importedMedia(): ImportedMediaRows
    {
        $rows = self::getContainer()->get('test.'.ImportedMediaRows::class);
        self::assertInstanceOf(DbalImportedMediaRows::class, $rows);

        return $rows;
    }

    protected function storedImportedMedia(string $sha256): array
    {
        return array_map(
            static fn (array $row): array => [(int) $row[0], (string) $row[1], (string) $row[2]],
            $this->connection()->fetchAllNumeric('SELECT image_id, created_at, updated_at FROM '.DbalImportedMediaRows::TABLE.' WHERE sha256 = ?', [$sha256]),
        );
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

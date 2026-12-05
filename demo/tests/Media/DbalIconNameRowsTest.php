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

namespace App\Tests\Media;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Media\Icon\IconNameRows;
use OpenStudio\CmsBundle\Symfony\Media\DbalIconNameRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Media\IconNameRowsContract;

/**
 * The icon names on a Symfony application: rows of `cms_icon` through DBAL.
 */
final class DbalIconNameRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use IconNameRowsContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalIconNameRows::TABLE);
    }

    protected function iconNames(): IconNameRows
    {
        $names = self::getContainer()->get('test.'.IconNameRows::class);
        self::assertInstanceOf(DbalIconNameRows::class, $names);

        return $names;
    }

    protected function storedIconDates(int $imageId): array
    {
        $row = $this->connection()->fetchNumeric('SELECT created_at, updated_at FROM '.DbalIconNameRows::TABLE.' WHERE image_id = ?', [$imageId]);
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

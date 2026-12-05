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
use OpenStudio\CmsBundle\Media\Video\VideoConversionRows;
use OpenStudio\CmsBundle\Symfony\Media\DbalVideoConversionRows;
use OpenStudio\CmsBundle\Tests\Contract\Media\VideoConversionRowsContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The conversions of the videos on a Symfony application: rows of
 * `cms_video_conversion` through DBAL.
 */
final class DbalVideoConversionRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use VideoConversionRowsContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalVideoConversionRows::TABLE);
    }

    protected function conversions(): VideoConversionRows
    {
        $conversions = self::getContainer()->get('test.'.VideoConversionRows::class);
        self::assertInstanceOf(DbalVideoConversionRows::class, $conversions);

        return $conversions;
    }

    protected function storedConversionDates(int $conversionId): array
    {
        $row = $this->connection()->fetchNumeric('SELECT created_at, updated_at FROM '.DbalVideoConversionRows::TABLE.' WHERE id = ?', [$conversionId]);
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

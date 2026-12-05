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
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\Storage\ContentStepRows;
use OpenStudio\CmsBundle\Symfony\Content\DbalContentStepRows;
use OpenStudio\CmsBundle\Tests\Contract\Content\ContentStepRowsContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The steps of Undo on a Symfony application: rows of `cms_content_step` through DBAL.
 */
final class DbalContentStepRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use ContentStepRowsContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalContentStepRows::TABLE);
    }

    protected function stepRows(): ContentStepRows
    {
        $rows = self::getContainer()->get('test.'.ContentStepRows::class);
        self::assertInstanceOf(DbalContentStepRows::class, $rows);

        return $rows;
    }

    protected function storedStepDates(int $id): array
    {
        $row = $this->connection()->fetchNumeric('SELECT created_at, updated_at FROM '.DbalContentStepRows::TABLE.' WHERE id = ?', [$id]);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    protected function storedStepCount(ContentKey $key): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalContentStepRows::TABLE.' WHERE content_kind = ? AND content_id = ? AND locale = ?', [$key->kind, $key->id, $key->locale]);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

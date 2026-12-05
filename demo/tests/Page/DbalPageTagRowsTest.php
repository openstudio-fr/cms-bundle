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

namespace App\Tests\Page;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTagRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageTagRowsContract;

/**
 * The tags on a Symfony application: rows of `cms_tag` through DBAL, four-byte characters stored as they are.
 */
final class DbalPageTagRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use PageTagRowsContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalPageTagRows::TABLE);
    }

    public function testFourByteCharactersAreStoredAsTheyAre(): void
    {
        $tag = $this->pageTagRows()->add('Étiquette 📷', null, null);

        self::assertSame('Étiquette 📷', $this->connection()->fetchOne('SELECT name FROM '.DbalPageTagRows::TABLE.' WHERE id = ?', [$tag->id]));
    }

    protected function pageTagRows(): PageTagRows
    {
        $rows = self::getContainer()->get('test.'.PageTagRows::class);
        self::assertInstanceOf(DbalPageTagRows::class, $rows);

        return $rows;
    }

    protected function storedTagDates(int $id): array
    {
        $row = $this->connection()->fetchNumeric('SELECT created_at, updated_at FROM '.DbalPageTagRows::TABLE.' WHERE id = ?', [$id]);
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

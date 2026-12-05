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
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Page\Storage\PageRevisionRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRevisionRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageRevisionRowsContract;

/**
 * The versions of the pages on a Symfony application: rows of `cms_page_revision` through DBAL, four-byte
 * characters stored as they are.
 */
final class DbalPageRevisionRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use PageRevisionRowsContract;

    protected function setUp(): void
    {
        // The pages go with what holds a key to them.
        $this->connection()->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
        $this->connection()->executeStatement('DELETE FROM '.DbalPageRevisionRows::TABLE);
    }

    public function testFourByteCharactersAreStoredAsTheyAre(): void
    {
        $page = $this->aPage();
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot("{\"t\":\"\u{1F4F7}\"}", null, null), null, null);

        self::assertSame("{\"t\":\"\u{1F4F7}\"}", $this->connection()->fetchOne('SELECT document FROM '.DbalPageRevisionRows::TABLE.' WHERE page_id = ?', [$page]));
    }

    protected function revisionRows(): PageRevisionRows
    {
        $rows = self::getContainer()->get('test.'.PageRevisionRows::class);
        self::assertInstanceOf(DbalPageRevisionRows::class, $rows);

        return $rows;
    }

    protected function aPage(): int
    {
        $this->connection()->insert(DbalPageRows::TABLE, ['page_type' => 'contract']);

        return (int) $this->connection()->lastInsertId();
    }

    protected function storedRevisionDates(int $id): array
    {
        $row = $this->connection()->fetchNumeric('SELECT created_at, updated_at FROM '.DbalPageRevisionRows::TABLE.' WHERE id = ?', [$id]);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    protected function storedRevisionAuthor(int $id): ?int
    {
        $value = $this->connection()->fetchOne('SELECT created_by FROM '.DbalPageRevisionRows::TABLE.' WHERE id = ?', [$id]);

        return null === $value || false === $value ? null : (int) $value;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

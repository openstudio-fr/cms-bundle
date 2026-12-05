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

namespace App\Tests\Menu;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Symfony\Menu\DbalMenuRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Menu\MenuRowsContract;

/**
 * The menus on a Symfony application: rows of `cms_menu`, `cms_menu_i18n`,
 * `cms_menu_item` and `cms_menu_item_i18n` through DBAL, four-byte characters
 * stored as they are.
 */
final class DbalMenuRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use MenuRowsContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalMenuRows::TABLE);
    }

    protected function menuRows(): MenuRows
    {
        $rows = self::getContainer()->get('test.'.MenuRows::class);
        self::assertInstanceOf(DbalMenuRows::class, $rows);

        return $rows;
    }

    protected function storedMenuDates(int $menuId): array
    {
        return $this->dates(DbalMenuRows::TABLE, $menuId);
    }

    protected function storedEntryDates(int $entryId): array
    {
        return $this->dates(DbalMenuRows::ENTRIES, $entryId);
    }

    protected function storedTitleRows(int $menuId): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalMenuRows::TITLES.' WHERE id = ?', [$menuId]);
    }

    protected function storedLabelRows(int $entryId): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalMenuRows::LABELS.' WHERE id = ?', [$entryId]);
    }

    /**
     * @return array{string, string}
     */
    private function dates(string $table, int $id): array
    {
        $row = $this->connection()->fetchNumeric('SELECT created_at, updated_at FROM '.$table.' WHERE id = ?', [$id]);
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

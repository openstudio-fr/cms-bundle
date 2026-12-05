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
use OpenStudio\CmsBundle\Page\Storage\PageTypeDescription;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTypeRows;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageTypeRowsContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The page types on a Symfony application: rows of `cms_page_type` and `cms_page_type_i18n` through DBAL, four-byte
 * characters stored as they are.
 */
final class DbalPageTypeRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use PageTypeRowsContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalPageTypeRows::TABLE);
    }

    public function testFourByteCharactersAreStoredAsTheyAre(): void
    {
        $id = $this->pageTypeRows()->describe('contract-bytes', 'fr_FR', 'Titre 📷', 'Description 📷', new PageTypeDescription('Brief 📷', null, null, null, '[{"label":"📷"}]'));

        self::assertSame(['Brief 📷', '[{"label":"📷"}]'], $this->connection()->fetchNumeric('SELECT brief, fields FROM '.DbalPageTypeRows::TABLE.' WHERE id = ?', [$id]));
        self::assertSame(['Titre 📷', 'Description 📷'], $this->connection()->fetchNumeric('SELECT title, description FROM '.DbalPageTypeRows::TEXTS.' WHERE id = ?', [$id]));
    }

    protected function pageTypeRows(): PageTypeRows
    {
        $rows = self::getContainer()->get('test.'.PageTypeRows::class);
        self::assertInstanceOf(DbalPageTypeRows::class, $rows);

        return $rows;
    }

    protected function storedTypeDates(int $id): array
    {
        $row = $this->connection()->fetchNumeric('SELECT created_at, updated_at FROM '.DbalPageTypeRows::TABLE.' WHERE id = ?', [$id]);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    protected function storedTypeTextRows(int $id): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalPageTypeRows::TEXTS.' WHERE id = ?', [$id]);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

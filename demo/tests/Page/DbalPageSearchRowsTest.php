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
use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageSearchRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use TheliaCMS\Tests\Contract\Page\PageSearchRowsContract;

/**
 * The search of the site on a Symfony application: `MATCH ... AGAINST` over `cms_page_search`, with the FULLTEXT index
 * of the schema. The connection commits each statement, so every row is searchable at once; the pages are removed at
 * the start of each case (the rest goes by the keys).
 */
final class DbalPageSearchRowsTest extends KernelTestCase
{
    use PageSearchRowsContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
    }

    public function testTheIndexRowsGoWithTheirPage(): void
    {
        $page = $this->storePage();
        $this->storeSearch($page, 'fr_FR', 'texte cascadix');
        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalPageSearchRows::TABLE.' WHERE page_id = ?', [$page]));

        $this->connection()->executeStatement('DELETE FROM '.DbalPageRows::TABLE.' WHERE id = ?', [$page]);

        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalPageSearchRows::TABLE.' WHERE page_id = ?', [$page]));
    }

    public function testTheFourByteCharactersAreStoredAsTheyAre(): void
    {
        $page = $this->storePage();
        $this->storeSearch($page, 'fr_FR', "texte \u{1F600} stockix");

        self::assertSame("texte \u{1F600} stockix", $this->connection()->fetchOne('SELECT content FROM '.DbalPageSearchRows::TABLE.' WHERE page_id = ?', [$page]));
    }

    protected function searchRows(): PageSearchRows
    {
        $rows = self::getContainer()->get('test.'.PageSearchRows::class);
        self::assertInstanceOf(DbalPageSearchRows::class, $rows);

        return $rows;
    }

    protected function storePage(array $columns = []): int
    {
        $this->connection()->insert(DbalPageRows::TABLE, $columns);

        return (int) $this->connection()->lastInsertId();
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $this->connection()->insert(DbalPageRows::TEXTS, ['id' => $pageId, 'locale' => $locale] + $columns);
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $this->connection()->insert(DbalPageContentRows::TABLE, ['page_id' => $pageId, 'locale' => $locale] + $columns);
    }

    protected function storeSearch(int $pageId, string $locale, string $content): void
    {
        $this->connection()->insert(DbalPageSearchRows::TABLE, ['page_id' => $pageId, 'locale' => $locale, 'content' => $content]);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

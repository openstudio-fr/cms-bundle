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
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use TheliaCMS\Tests\Contract\Page\PageContentRowsContract;

/**
 * The content of the pages on a Symfony application: rows of `cms_page_content` through DBAL, four-byte characters
 * stored as they are.
 */
final class DbalPageContentRowsTest extends KernelTestCase
{
    use PageContentRowsContract;

    protected function setUp(): void
    {
        // The contents go by the key.
        $this->connection()->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
    }

    public function testFourByteCharactersAreStoredAsTheyAre(): void
    {
        $page = $this->storePage(['model' => 2, 'content_kind' => 'contract-bytes']);
        $this->storeContent($page, 'fr_FR', ['draft_html' => "<p>\u{1F600}</p>", 'published_html' => "<p>P\u{1F600}</p>", 'published_at' => '2026-03-04 10:20:30']);

        self::assertSame("<p>\u{1F600}</p>", $this->connection()->fetchOne('SELECT draft_html FROM '.DbalPageContentRows::TABLE.' WHERE page_id = ?', [$page]));
        self::assertSame("<p>\u{1F600}</p>", $this->contentRows()->find($page, 'fr_FR')?->draftHtml);
        self::assertSame("<p>P\u{1F600}</p>", $this->contentRows()->publishedHtmlOfKind('fr_FR', 2, 'contract-bytes'));
    }

    public function testOnePerPageAndLanguageIsKeptByTheIndex(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', []);

        $this->expectException(\Doctrine\DBAL\Exception\UniqueConstraintViolationException::class);

        $this->storeContent($page, 'fr_FR', []);
    }

    protected function contentRows(): PageContentRows
    {
        $rows = self::getContainer()->get('test.'.PageContentRows::class);
        self::assertInstanceOf(DbalPageContentRows::class, $rows);

        return $rows;
    }

    protected function storePage(array $columns = []): int
    {
        $this->connection()->insert(DbalPageRows::TABLE, $columns);

        return (int) $this->connection()->lastInsertId();
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $this->connection()->insert(DbalPageContentRows::TABLE, ['page_id' => $pageId, 'locale' => $locale] + $columns);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

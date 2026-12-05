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
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageReportRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageReportRowsContract;

final class DbalPageReportRowsTest extends KernelTestCase
{
    use PageReportRowsContract;

    protected function setUp(): void
    {
        // The texts and the contents go by the keys.
        $this->connection()->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
    }

    public function testFourByteCharactersAreStoredAsTheyAreAndFound(): void
    {
        $page = $this->storePage();
        $this->storeTexts($page, 'zz_ZZ', ['title' => "Emoji\u{1F600}title"]);
        $this->storeContent($page, 'fr_FR', ['draft_document' => "{\"x\":\"\u{1F600}\"}", 'published_html' => "<img src=\"/a.jpg\" alt=\"\u{1F600}\">", 'published_at' => '2026-03-04 10:20:30']);

        self::assertSame([$page], array_map(static fn ($row): int => $row->pageId, $this->pageReportRows()->documentsHolding("\u{1F600}")));
        self::assertSame("{\"x\":\"\u{1F600}\"}", $this->pageReportRows()->documents()[0]->draftDocument);
        self::assertSame("<img src=\"/a.jpg\" alt=\"\u{1F600}\">", $this->pageReportRows()->publishedHtmlWithImagesOrLinks(new \DateTimeImmutable(), 0, 10)[0]->html);
        self::assertSame("Emoji\u{1F600}title", $this->pageReportRows()->pickable("\u{1F600}", 'zz_ZZ', [], 20)[0]->name);
    }

    protected function pageReportRows(): PageReportRows
    {
        $rows = self::getContainer()->get('test.'.PageReportRows::class);
        self::assertInstanceOf(DbalPageReportRows::class, $rows);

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

    protected function defaultLocale(): string
    {
        $languages = self::getContainer()->get('test.'.Languages::class);
        self::assertInstanceOf(Languages::class, $languages);

        return $languages->default()->locale;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

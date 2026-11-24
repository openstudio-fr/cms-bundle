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
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTagRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use TheliaCMS\Tests\Contract\Page\PageListingContract;
use TheliaCMS\Tests\Contract\Page\PageRowsContract;

/**
 * The pages on a Symfony application: rows of `cms_page` and `cms_page_i18n` through DBAL, four-byte characters
 * stored as they are.
 */
final class DbalPageRowsTest extends KernelTestCase
{
    use PageListingContract;
    use PageRowsContract;

    private int $lastTag = 0;

    protected function setUp(): void
    {
        // The texts and the contents go by the keys.
        $this->connection()->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
    }

    public function testFourByteCharactersAreStoredAsTheyAre(): void
    {
        $id = $this->storePage(['content_kind' => "k\u{1F600}", 'fields' => "{\"a\":\"\u{1F600}\"}"]);
        $this->storeTexts($id, 'fr_FR', ['title' => "T\u{1F600}", 'description' => "D\u{1F600}", 'canonical' => "https://example.test/\u{1F600}"]);

        self::assertSame(["k\u{1F600}", "{\"a\":\"\u{1F600}\"}"], $this->connection()->fetchNumeric('SELECT content_kind, fields FROM '.DbalPageRows::TABLE.' WHERE id = ?', [$id]));
        self::assertSame("k\u{1F600}", $this->pageRows()->find($id)?->contentKind);
        self::assertSame("T\u{1F600}", $this->pageRows()->textsIn($id, 'fr_FR')->title);
        self::assertSame("D\u{1F600}", $this->pageRows()->textsIn($id, 'fr_FR')->description);
        self::assertSame("https://example.test/\u{1F600}", $this->pageRows()->textsIn($id, 'fr_FR')->canonical);
    }

    protected function pageRows(): PageRows
    {
        $rows = self::getContainer()->get('test.'.PageRows::class);
        self::assertInstanceOf(DbalPageRows::class, $rows);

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

    protected function aTag(): int
    {
        return (new DbalPageTagRows($this->connection()))->add('Étiquette de contrat '.++$this->lastTag.uniqid(), null, null)->id;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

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
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageContentRowsContract;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageContentWritesContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The content of the pages on a Symfony application: rows of `cms_page_content` through DBAL, four-byte characters
 * stored as they are.
 */
final class DbalPageContentRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use PageContentRowsContract;
    use PageContentWritesContract;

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

    public function testFourByteCharactersAreWrittenAsTheyAre(): void
    {
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', "{\"d\":\"\u{1F600}\"}", "<p>D\u{1F600}</p>", null, null, 1);
        $this->contentRows()->publish($page, 'fr_FR', new ContentSnapshot('doc', "<p>P\u{1F600}</p>", null));

        self::assertSame("<p>D\u{1F600}</p>", $this->storedColumn($page, 'fr_FR', 'draft_html'));
        self::assertSame("<p>P\u{1F600}</p>", $this->storedColumn($page, 'fr_FR', 'published_html'));
    }

    /** The key to the page refuses a row for a page that does not exist, and the page takes its rows with it. */
    public function testTheKeyOfThePageRefusesAnOrphanAndCascades(): void
    {
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', 'd', '<p>d</p>', null, null, 1);

        $this->connection()->executeStatement('DELETE FROM '.DbalPageRows::TABLE.' WHERE id = ?', [$page]);

        self::assertSame(0, $this->storedRowCount($page));

        $this->expectException(\Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException::class);

        $this->contentRows()->saveDraft($page, 'fr_FR', 'd', '<p>d</p>', null, null, 1);
    }

    /** The claim holds the row until the unit ends: a second connection that claims it waits, and gives up. */
    public function testTheClaimLocksTheRowForAnotherConnection(): void
    {
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', 'd', '<p>d</p>', null, null, 1);
        $other = DriverManager::getConnection($this->connection()->getParams());
        $other->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
        $this->connection()->beginTransaction();

        try {
            $this->contentRows()->claimDraft($page, 'fr_FR', 1);

            $other->beginTransaction();

            try {
                (new DbalPageContentRows($other))->claimDraft($page, 'fr_FR', 1);
                self::fail('The row is locked by the first claim.');
            } catch (LockWaitTimeoutException) {
                // The first writer holds the draft.
            } finally {
                $other->rollBack();
            }
        } finally {
            $this->connection()->rollBack();
        }

        self::assertSame(1, (new DbalPageContentRows($other))->claimDraft($page, 'fr_FR', 1), 'Free once the first unit ended.');
    }

    protected function storedColumn(int $pageId, string $locale, string $column): ?string
    {
        $value = $this->connection()->fetchOne('SELECT '.$column.' FROM '.DbalPageContentRows::TABLE.' WHERE page_id = ? AND locale = ?', [$pageId, $locale]);

        return \is_string($value) ? $value : null;
    }

    protected function storedRowCount(int $pageId): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalPageContentRows::TABLE.' WHERE page_id = ?', [$pageId]);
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

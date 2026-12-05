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
use OpenStudio\CmsBundle\Page\Storage\PageListCriteria;
use OpenStudio\CmsBundle\Page\Storage\PageListRows;
use OpenStudio\CmsBundle\Page\Storage\PagePlace;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageListRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTagRows;
use OpenStudio\CmsBundle\Symfony\Security\AdministratorIdentifiers;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageListRowsContract;

/**
 * The list of the back office on a Symfony application: the statements of the port run through DBAL on `cms_page`,
 * `cms_page_i18n` and `cms_page_content`, four-byte characters stored as they are.
 */
final class DbalPageListRowsTest extends KernelTestCase
{
    use PageListRowsContract;

    private int $lastTag = 0;

    protected function setUp(): void
    {
        // The texts and the contents go by the keys.
        $this->connection()->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
    }

    public function testFourByteCharactersAreStoredAsTheyAreAndFound(): void
    {
        $id = $this->storePage(['page_type' => 'bytes-list-contract']);
        $this->storeTexts($id, 'fr_FR', ['title' => "T\u{1F600}"]);
        $criteria = new PageListCriteria(now: new \DateTimeImmutable(), search: "\u{1F600}", pageType: 'bytes-list-contract');

        self::assertSame("T\u{1F600}", $this->connection()->fetchOne('SELECT title FROM '.DbalPageRows::TEXTS.' WHERE id = ?', [$id]));
        self::assertSame("T\u{1F600}", $this->pageListRows()->matching('fr_FR', $criteria, 0, 10)[0]->texts->title);
        self::assertSame(1, $this->pageListRows()->countMatching('fr_FR', $criteria));

        $binned = $this->storePage(['page_type' => 'bytes-list-contract', 'deleted_at' => '2026-01-01 00:00:00']);
        $this->storeTexts($binned, 'fr_FR', ['title' => "B\u{1F600}"]);
        $titleInTheBin = $this->pageListRows()->binned('fr_FR', "\u{1F600}");
        self::assertSame([$binned], array_map(static fn ($listed): int => $listed->page->id, $titleInTheBin));
        self::assertSame("B\u{1F600}", $titleInTheBin[0]->texts->title);
    }

    protected function pageListRows(): PageListRows
    {
        $rows = self::getContainer()->get('test.'.PageListRows::class);
        self::assertInstanceOf(DbalPageListRows::class, $rows);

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
        return (new DbalPageTagRows($this->connection()))->add('Étiquette de liste '.++$this->lastTag.uniqid(), null, null)->id;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    protected function anAuthor(string $name): int
    {
        // The name is the identifier of the account: an account of an earlier run under the same name is replaced.
        $this->connection()->executeStatement('DELETE FROM '.AdministratorIdentifiers::TABLE.' WHERE user_identifier = ?', [$name]);
        $this->connection()->insert(AdministratorIdentifiers::TABLE, ['user_identifier' => $name]);

        return (int) $this->connection()->lastInsertId();
    }

    protected function moveUnder(int $pageId, int $parent): void
    {
        (new DbalPageRows($this->connection()))->arrange([new PagePlace($pageId, $parent, 0)], null);
    }
}

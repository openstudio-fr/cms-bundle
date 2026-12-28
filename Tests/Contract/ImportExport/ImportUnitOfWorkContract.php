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

namespace OpenStudio\CmsBundle\Tests\Contract\ImportExport;

/**
 * The import is one unit of work: the pages, their texts, their contents, their search rows and their addresses go
 * through the storage on the connection of the transaction the importer opens, so a file that fails halfway leaves the
 * site as it was. Played outside any transaction of the suite, so that the commit and the rollback are real.
 */
trait ImportUnitOfWorkContract
{
    use TransfersASite;

    private const string TRIGGER = 'cms_test_refuse_search_of_import';

    public function testAFileThatFailsHalfwayLeavesNothingOfThePagesItAlreadyWrote(): void
    {
        $before = $this->lastPage();
        $this->writeOnTheSite(\sprintf(
            "CREATE TRIGGER %s BEFORE INSERT ON cms_page_search FOR EACH ROW BEGIN IF NEW.content LIKE '%%Refusedword%%' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'; END IF; END",
            self::TRIGGER,
        ));

        try {
            $this->import(['pages' => [$this->pageOfAWord('Importedfirst', 'Firstword'), $this->pageOfAWord('Importedsecond', 'Refusedword')]]);
            self::fail('The search row of the second page is refused, so the import fails.');
        } catch (\Throwable $throwable) {
            self::assertStringContainsString('refused by the test', $throwable->getMessage().$throwable->getPrevious()?->getMessage());
        } finally {
            $this->writeOnTheSite('DROP TRIGGER IF EXISTS '.self::TRIGGER);
        }

        self::assertSame(['pages' => 0, 'texts' => 0, 'contents' => 0, 'search' => 0], $this->writtenAfter($before), 'Nothing of the file is left.');
        self::assertFalse($this->isAnAddress('import-uow-importedfirst'), 'No address.');
    }

    public function testTheSameFileWithoutTheRefusalCommitsEveryPageWithItsContentSearchRowAndAddress(): void
    {
        $before = $this->lastPage();

        $report = $this->import(['pages' => [$this->pageOfAWord('Importedfirst', 'Firstword'), $this->pageOfAWord('Importedsecond', 'Secondword')]]);

        self::assertSame(['pages' => 2], $report->createdCounts());
        self::assertSame(['pages' => 2, 'texts' => 2, 'contents' => 2, 'search' => 2], $this->writtenAfter($before));
        self::assertTrue($this->isAnAddress('import-uow-importedfirst'));
        self::assertTrue($this->isAnAddress('import-uow-importedsecond'));
    }

    /** Whether a page answers at this address. */
    abstract protected function isAnAddress(string $address): bool;

    private function lastPage(): int
    {
        return (int) $this->rowsOfTheSite('SELECT COALESCE(MAX(id), 0) AS last FROM cms_page')[0]['last'];
    }

    /**
     * @return array{pages: int, texts: int, contents: int, search: int}
     */
    private function writtenAfter(int $page): array
    {
        $count = fn (string $table, string $column): int => (int) $this->rowsOfTheSite(\sprintf('SELECT COUNT(*) AS rows_written FROM %s WHERE %s > %d', $table, $column, $page))[0]['rows_written'];

        return ['pages' => $count('cms_page', 'id'), 'texts' => $count('cms_page_i18n', 'id'), 'contents' => $count('cms_page_content', 'page_id'), 'search' => $count('cms_page_search', 'page_id')];
    }

    /**
     * @return array<string, mixed>
     */
    private function pageOfAWord(string $title, string $word): array
    {
        $page = $this->pageOfAFile($title, '<p>'.$word.'</p>', '<p>'.$word.'</p>');
        $page['translations'][$this->localeOfTheSite()]['slug'] = 'import-uow-'.strtolower($title);

        return $page;
    }
}

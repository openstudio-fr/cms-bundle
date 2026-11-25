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

namespace TheliaCMS\Tests\Integration\Page;

use OpenStudio\CmsBundle\Page\Admin\PageSort;
use OpenStudio\CmsBundle\Page\Admin\PageStatus;
use OpenStudio\CmsBundle\Page\Storage\PageListCriteria;
use OpenStudio\CmsBundle\Page\Storage\PageListRows;
use OpenStudio\CmsBundle\Page\Storage\PagePlace;
use Propel\Runtime\Map\TableMap;
use Propel\Runtime\Propel;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContent;
use TheliaCMS\Model\CmsPageI18n;
use TheliaCMS\Page\PropelPageListRows;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Page\PropelPageTagRows;
use TheliaCMS\Tests\Contract\Page\PageListRowsContract;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * The list of the back office on Thelia: the statements of the port run on the connection of the models, the rows of
 * the cases written by the models (which spell four-byte characters out) and by SQL for the stored form.
 *
 * Without the instance pool of Propel for the contract: the list reads by SQL and never gives an object back, and the
 * pool would give back the object a case wrote.
 */
final class PropelPageListRowsTest extends IntegrationTestCase
{
    use CountsStatements;
    use PageListRowsContract;

    private int $lastTag = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();
    }

    protected function tearDown(): void
    {
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    /** The models spell four-byte characters out: the list decodes what it reads, and spells the search out to find it. */
    public function testFourByteCharactersAreStoredAsReferencesAndReadAsCharacters(): void
    {
        $parent = $this->storePage(['page_type' => 'bytes-list-contract']);
        $id = $this->storePage(['page_type' => 'bytes-list-contract', 'parent' => $parent]);
        $this->storeTexts($id, 'fr_FR', ['title' => "T\u{1F600}"]);
        $this->storeTexts($parent, 'fr_FR', ['title' => "P\u{1F600}"]);
        $this->storeContent($id, 'fr_FR', ['draft_html' => "<p>\u{1F600}</p>", 'published_html' => "<p>\u{1F600}</p>", 'published_at' => '2026-03-04 10:20:30']);
        $other = $this->storePage(['page_type' => 'bytes-list-contract']);
        $this->storeTexts($other, 'en_US', ['title' => "Other \u{1F600}"]);
        $titles = Propel::getConnection('TheliaMain')->prepare('SELECT title FROM cms_page_i18n WHERE id = ? AND locale = ?');
        $titles->execute([$id, 'fr_FR']);
        $criteria = new PageListCriteria(now: new \DateTimeImmutable(), search: "T\u{1F600}", pageType: 'bytes-list-contract');

        self::assertSame('T&#128512;', $titles->fetchColumn(), 'The raw table holds the reference.');
        self::assertSame("T\u{1F600}", $this->pageListRows()->matching('fr_FR', $criteria, 0, 10)[0]->texts->title);
        self::assertSame(1, $this->pageListRows()->countMatching('fr_FR', $criteria));
        self::assertSame("T\u{1F600}", $this->pageListRows()->tree('fr_FR', [$parent])[$parent][0]->texts->title);
        self::assertSame("<p>\u{1F600}</p>", $this->pageListRows()->contentsOf([$id], 'fr_FR')[$id]->draftHtml);
        self::assertSame("Other \u{1F600}", $this->pageListRows()->titlesInOtherLanguages([$other], 'fr_FR')[$other]);
        self::assertSame("P\u{1F600}", $this->pageListRows()->ancestorTitles([$id], 'fr_FR')[$parent]['title']);
    }

    /** Every gesture is one read whatever the number of pages it names, and none reads when it is given nothing. */
    public function testEveryGestureCostsOneStatementWhateverTheNumberOfPages(): void
    {
        $parent = $this->storePage(['page_type' => self::LIST_TYPE]);
        $ids = [];

        foreach (range(1, 6) as $position) {
            $ids[] = $id = $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $parent, 'position' => $position]);
            $this->storeTexts($id, 'en_US', ['title' => 'Page '.$position]);
            $this->storeContent($id, 'fr_FR', ['published_at' => '2026-01-01 00:00:00']);
        }

        $every = new PageListCriteria(now: new \DateTimeImmutable(), search: 'Page', sort: PageSort::Modified, pageType: self::LIST_TYPE, statuses: [PageStatus::Draft]);

        self::assertSame(1, $this->statementsFor(fn () => $this->pageListRows()->tree('fr_FR', [0, $parent])));
        self::assertSame(1, $this->statementsFor(fn () => $this->pageListRows()->matching('fr_FR', $every, 0, 50)));
        self::assertSame(1, $this->statementsFor(fn () => $this->pageListRows()->countMatching('fr_FR', $every)));
        self::assertSame(1, $this->statementsFor(fn () => $this->pageListRows()->contentsOf($ids, 'fr_FR')));
        self::assertSame(1, $this->statementsFor(fn () => $this->pageListRows()->titlesInOtherLanguages($ids, 'fr_FR')));
        self::assertSame(2, $this->statementsFor(fn () => $this->pageListRows()->ancestorTitles($ids, 'fr_FR')), 'One per level: the pages, then their parent, which is under the root of the site.');
        self::assertSame(1, $this->statementsFor(fn () => $this->pageListRows()->ancestorTitles([$parent, ...$ids], 'fr_FR')), 'A page above that is given too is read once: one level.');
        self::assertSame(0, $this->statementsFor(fn () => $this->pageListRows()->ancestorTitles([0], 'fr_FR')), 'The root of the site is no page: nothing to read.');
        self::assertSame(0, $this->statementsFor(fn () => $this->pageListRows()->tree('fr_FR', [])));
        self::assertSame(0, $this->statementsFor(fn () => $this->pageListRows()->contentsOf([], 'fr_FR')));
        self::assertSame(0, $this->statementsFor(fn () => $this->pageListRows()->titlesInOtherLanguages([], 'fr_FR')));
        self::assertSame(0, $this->statementsFor(fn () => $this->pageListRows()->ancestorTitles([], 'fr_FR')));
    }

    protected function pageListRows(): PageListRows
    {
        return new PropelPageListRows();
    }

    protected function storePage(array $columns = []): int
    {
        $page = new CmsPage();
        $page->fromArray($columns, TableMap::TYPE_FIELDNAME);
        $page->save();
        $this->clearDates('cms_page', 'id', (int) $page->getId(), $columns);

        return (int) $page->getId();
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $texts = new CmsPageI18n();
        $texts->fromArray(['id' => $pageId, 'locale' => $locale] + $columns, TableMap::TYPE_FIELDNAME);
        $texts->save();
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $content = new CmsPageContent();
        $content->fromArray(['page_id' => $pageId, 'locale' => $locale] + $columns, TableMap::TYPE_FIELDNAME);
        $content->save();
        $this->clearDates('cms_page_content', 'id', (int) $content->getId(), $columns);
    }

    /**
     * The timestampable behaviour of the models gives a date back to a column set to null: a case that wants none
     * clears it by SQL after the save.
     *
     * @param array<string, int|string|null> $columns
     */
    private function clearDates(string $table, string $key, int $id, array $columns): void
    {
        foreach (['created_at', 'updated_at'] as $column) {
            if (\array_key_exists($column, $columns) && null === $columns[$column]) {
                Propel::getConnection('TheliaMain')->prepare('UPDATE '.$table.' SET '.$column.' = NULL WHERE '.$key.' = ?')->execute([$id]);
            }
        }
    }

    protected function aTag(): int
    {
        return (new PropelPageTagRows())->add('Étiquette de liste '.++$this->lastTag.uniqid(), null, null)->id;
    }

    protected function moveUnder(int $pageId, int $parent): void
    {
        (new PropelPageRows())->arrange([new PagePlace($pageId, $parent, 0)], null);
    }
}

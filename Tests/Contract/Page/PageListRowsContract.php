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

namespace TheliaCMS\Tests\Contract\Page;

use OpenStudio\CmsBundle\Page\Admin\PageDate;
use OpenStudio\CmsBundle\Page\Admin\PageSort;
use OpenStudio\CmsBundle\Page\Admin\PageStatus;
use OpenStudio\CmsBundle\Page\Storage\AdminListedPage;
use OpenStudio\CmsBundle\Page\Storage\PageListCriteria;
use OpenStudio\CmsBundle\Page\Storage\PageListRows;
use OpenStudio\CmsBundle\Storage\StoredTime;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The contract of the list of the back office (lot J3c), written once and run with each adapter: the tree, the pages
 * that match a filter, a state, a period or a sort, the contents of the pages shown, the title in another language and
 * the titles of the ancestors.
 *
 * A state is decided at an instant given to the second, so each case puts a date on the boundary and reads the answer
 * of PageStatus::resolve() next to the one of the port. An order is the one of the column: a case where the order of
 * the bytes is not the order of the collation (case, accent, space at the end) proves the database sorts it.
 */
trait PageListRowsContract
{
    private const string LIST_TYPE = 'list-contract';

    private const string NOW = '2026-06-15 12:00:00';

    abstract protected function pageListRows(): PageListRows;

    /**
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storePage(array $columns = []): int;

    /**
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storeTexts(int $pageId, string $locale, array $columns): void;

    /**
     * Stores the content of a page in a language, by column name of `cms_page_content`, dates as `Y-m-d H:i:s`.
     *
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storeContent(int $pageId, string $locale, array $columns): void;

    abstract protected function aTag(): int;

    /**
     * Puts a page under another, by the gesture of the pages port of the adapter.
     */
    abstract protected function moveUnder(int $pageId, int $parent): void;

    public function testTheTreeGivesTheLivePagesUnderTheParentsByPositionThenId(): void
    {
        $first = $this->storePage(['page_type' => self::LIST_TYPE]);
        $second = $this->storePage(['page_type' => self::LIST_TYPE]);
        $late = $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $first, 'position' => 2]);
        $early = $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $first, 'position' => 1]);
        $tied = $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $first, 'position' => 1]);
        $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $first, 'deleted_at' => '2026-01-01 00:00:00']);
        $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $first, 'model' => 1]);
        $grandChild = $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $late]);
        $other = $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $second]);
        $this->storeTexts($early, 'fr_FR', ['title' => 'Premier', 'slug' => 'premier', 'chapo' => 'Chapô']);
        $this->storeTexts($early, 'en_US', ['title' => 'First']);
        $this->storeTexts($tied, 'en_US', ['title' => 'Only English']);

        $tree = $this->pageListRows()->tree('fr_FR', [$first, $second, $first]);

        self::assertSame([$first, $second], array_keys($tree), 'The parents with pages under them, and only those, by id.');
        self::assertSame([$early, $tied, $late], $this->idsOfListed($tree[$first]), 'By position, then id; neither the bin nor the models.');
        self::assertSame([$other], $this->idsOfListed($tree[$second]));
        self::assertSame('Premier', $tree[$first][0]->texts->title);
        self::assertSame('fr_FR', $tree[$first][0]->texts->locale);
        self::assertNull($tree[$first][0]->texts->slug, 'The list reads the title of the texts and nothing else.');
        self::assertNull($tree[$first][0]->texts->chapo);
        self::assertNull($tree[$first][1]->texts->title, 'A page with no title in the language.');
        self::assertSame('fr_FR', $tree[$first][1]->texts->locale);
        self::assertNull($tree[$first][2]->texts->title, 'A page with no row of texts.');
        self::assertSame([$grandChild], $this->idsOfListed($this->pageListRows()->tree('en_US', [$late])[$late]), 'Another level, in another language.');
        self::assertSame('First', $this->pageListRows()->tree('en_US', [$first])[$first][0]->texts->title);
        self::assertSame([], $this->pageListRows()->tree('fr_FR', []));
        self::assertSame([], $this->pageListRows()->tree('fr_FR', [$grandChild]), 'A page with nobody under it is absent.');
    }

    public function testTheTreeGivesEveryColumnOfAPage(): void
    {
        $parent = $this->storePage(['page_type' => self::LIST_TYPE]);
        $tag = $this->aTag();
        $id = $this->storePage([
            'parent' => $parent,
            'position' => 3,
            'visible' => 0,
            'page_type' => self::LIST_TYPE,
            'model' => 0,
            'content_kind' => 'kind-contract',
            'title_band' => 0,
            'fields' => '{"a":1}',
            'image_id' => 12,
            'tag_id' => $tag,
            'publish_at' => '2026-03-04 10:20:30',
            'unpublish_at' => '2036-04-05 11:21:31',
            'created_by' => 4,
            'updated_by' => 5,
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-02-03 04:05:06',
        ]);

        $page = $this->pageListRows()->tree('fr_FR', [$parent])[$parent][0]->page;

        self::assertSame($id, $page->id);
        self::assertSame([$parent, 3, 0, self::LIST_TYPE, 0, 'kind-contract', 0, '{"a":1}', 12, $tag, 4, 5], [$page->parent, $page->position, $page->visible, $page->pageType, $page->model, $page->contentKind, $page->titleBand, $page->fields, $page->imageId, $page->tagId, $page->createdBy, $page->updatedBy]);
        self::assertSame(['2026-03-04 10:20:30', '2036-04-05 11:21:31', '2026-01-02 03:04:05', '2026-02-03 04:05:06'], [$page->publishAt?->format(StoredTime::FORMAT), $page->unpublishAt?->format(StoredTime::FORMAT), $page->createdAt?->format(StoredTime::FORMAT), $page->updatedAt?->format(StoredTime::FORMAT)]);
        self::assertNull($page->deletedAt);
    }

    public function testASearchReadsTheTitleOfTheLanguageWithNoCaseNorAccent(): void
    {
        $accented = $this->aPage('Écrit à la main');
        $plain = $this->aPage('un ECRIT');
        $this->aPage('Autre chose');
        $englishOnly = $this->storePage(['page_type' => self::LIST_TYPE]);
        $this->storeTexts($englishOnly, 'en_US', ['title' => 'Écrit in English']);
        $this->storePage(['page_type' => self::LIST_TYPE]);

        self::assertSame([$accented, $plain], $this->idsMatching(['search' => 'ecrit']));
        self::assertSame([$accented, $plain], $this->idsMatching(['search' => 'ÉCRIT']));
        self::assertSame([$accented], $this->idsMatching(['search' => 'à la']));
        self::assertSame([], $this->idsMatching(['search' => 'English']), 'The title in another language does not match.');
        self::assertSame([$englishOnly], $this->idsMatching(['search' => 'English'], 'en_US'));
        self::assertSame(2, $this->pageListRows()->countMatching('fr_FR', $this->criteria(['search' => 'ecrit'])));
    }

    public function testATitleWithAFourByteCharacterIsFoundAndRead(): void
    {
        $id = $this->aPage("Fête \u{1F600} du jour");
        $this->aPage('Fête sans visage');

        self::assertSame([$id], $this->idsMatching(['search' => "\u{1F600}"]));
        self::assertSame("Fête \u{1F600} du jour", $this->pageListRows()->matching('fr_FR', $this->criteria(['search' => "\u{1F600}"]), 0, 10)[0]->texts->title);
    }

    public function testEachFilterKeepsItsPages(): void
    {
        $tag = $this->aTag();
        $otherTag = $this->aTag();
        $parent = $this->storePage(['page_type' => 'list-contract-parent']);
        $plain = $this->aPage('Plain');
        $hidden = $this->aPage('Hidden', ['visible' => 0]);
        $tagged = $this->aPage('Tagged', ['tag_id' => $tag, 'updated_by' => 7]);
        $retagged = $this->aPage('Retagged', ['tag_id' => $otherTag, 'updated_by' => 8]);
        $inside = $this->aPage('Inside', ['parent' => $parent]);
        $this->aPage('Binned', ['deleted_at' => '2026-01-01 00:00:00']);
        $this->aPage('Model', ['model' => 1]);
        $this->aPage('Other type', ['page_type' => 'list-contract-other']);

        self::assertSame([$hidden, $inside, $plain, $retagged, $tagged], $this->idsMatching([]), 'The live pages of the type: neither the bin nor the models.');
        self::assertSame([$inside, $plain, $retagged, $tagged], $this->idsMatching(['visible' => true]));
        self::assertSame([$hidden], $this->idsMatching(['visible' => false]));
        self::assertSame([$tagged], $this->idsMatching(['tagId' => $tag]));
        self::assertSame([$hidden, $inside, $plain], $this->idsMatching(['untagged' => true]));
        self::assertSame([$hidden, $inside, $plain], $this->idsMatching(['untagged' => true, 'tagId' => $tag]), 'No tag wins.');
        self::assertSame([$tagged], $this->idsMatching(['author' => 7]));
        self::assertSame([$inside], $this->idsMatching(['inside' => $parent]));
        self::assertSame([$tagged], $this->idsMatching(['tagId' => $tag, 'visible' => true, 'author' => 7]), 'The filters add up.');
        self::assertSame([], $this->idsMatching(['tagId' => $tag, 'author' => 8]));
        self::assertSame(5, $this->pageListRows()->countMatching('fr_FR', $this->criteria([])));
    }

    public function testThePagesInsideAPageComeInTheOrderOfTheSiteUnlessASortIsAsked(): void
    {
        $parent = $this->storePage(['page_type' => 'list-contract-parent']);
        $late = $this->aPage('Alpha', ['parent' => $parent, 'position' => 2]);
        $early = $this->aPage('Omega', ['parent' => $parent, 'position' => 1]);
        $tied = $this->aPage('Beta', ['parent' => $parent, 'position' => 1]);

        self::assertSame([$early, $tied, $late], $this->idsMatching(['inside' => $parent]));
        self::assertSame([$early, $tied, $late], $this->idsMatching(['inside' => $parent, 'descending' => true]), 'The direction is the sort\'s: none asked, none read.');
        self::assertSame([$late, $tied, $early], $this->idsMatching(['inside' => $parent, 'sort' => PageSort::Title]));
    }

    public function testEachStateKeepsExactlyItsPagesAndPhpNamesTheSameState(): void
    {
        $now = new \DateTimeImmutable(self::NOW);
        $pages = [];
        $cases = [
            'draft with no content' => [[], null, PageStatus::Draft],
            'draft hidden with no content' => [['visible' => 0], null, PageStatus::Draft],
            'draft with a content never published' => [[], ['draft_html' => '<p>x</p>'], PageStatus::Draft],
            'content only in another language' => [[], false, PageStatus::Draft],
            'published' => [[], ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00'], PageStatus::Published],
            'published with no change date' => [[], ['published_at' => '2026-06-01 10:00:00', 'updated_at' => null], PageStatus::Published],
            'published after its last change' => [[], ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-05-01 10:00:00'], PageStatus::Published],
            'modified one second after' => [[], ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:01'], PageStatus::ModifiedSincePublish],
            'published at the second the page goes online' => [['publish_at' => self::NOW], ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00'], PageStatus::Published],
            'scheduled one second ahead' => [['publish_at' => '2026-06-15 12:00:01'], ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00'], PageStatus::Scheduled],
            'scheduled and modified' => [['publish_at' => '2026-07-01 00:00:00'], ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-02 10:00:00'], PageStatus::Scheduled],
            'online until one second ahead' => [['unpublish_at' => '2026-06-15 12:00:01'], ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00'], PageStatus::Published],
            'expired at the second' => [['unpublish_at' => self::NOW], ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00'], PageStatus::Unpublished],
            'expired before it went online' => [['publish_at' => '2026-07-01 00:00:00', 'unpublish_at' => '2026-06-10 00:00:00'], ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00'], PageStatus::Unpublished],
            'hidden and published' => [['visible' => 0], ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00'], PageStatus::Unpublished],
            'hidden and scheduled' => [['visible' => 0, 'publish_at' => '2026-07-01 00:00:00'], ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00'], PageStatus::Unpublished],
        ];

        foreach ($cases as $name => [$columns, $content, $expected]) {
            $pages[$name] = $this->aPage($name, $columns);

            if (false === $content) {
                $this->storeContent($pages[$name], 'en_US', ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00']);
            } elseif (null !== $content) {
                $this->storeContent($pages[$name], 'fr_FR', $content);
            }
        }

        $contents = $this->pageListRows()->contentsOf(array_values($pages), 'fr_FR');
        $listed = [];

        foreach ($this->pageListRows()->matching('fr_FR', $this->criteria([]), 0, 1000) as $row) {
            $listed[$row->page->id] = $row->page;
        }

        foreach ($cases as $name => [, , $expected]) {
            self::assertSame($expected, PageStatus::resolve($listed[$pages[$name]], $contents[$pages[$name]] ?? null, $now), 'PHP: '.$name);
        }

        foreach (PageStatus::cases() as $status) {
            $expectedIds = [];

            foreach ($cases as $name => [, , $expected]) {
                if ($expected === $status) {
                    $expectedIds[] = $pages[$name];
                }
            }

            sort($expectedIds);
            $ids = $this->idsMatching(['statuses' => [$status]]);
            sort($ids);

            self::assertSame($expectedIds, $ids, 'The database: '.$status->value);
            self::assertSame(\count($expectedIds), $this->pageListRows()->countMatching('fr_FR', $this->criteria(['statuses' => [$status]])), 'The total: '.$status->value);
        }

        $union = $this->idsMatching(['statuses' => [PageStatus::Scheduled, PageStatus::ModifiedSincePublish]]);
        sort($union);
        self::assertSame([$pages['modified one second after'], $pages['scheduled one second ahead'], $pages['scheduled and modified']], $union, 'Several states: the pages of any of them.');
        self::assertCount(\count($cases), $this->idsMatching(['statuses' => PageStatus::cases()]), 'Every state: every page.');
    }

    public function testTheStateIsDecidedAtTheInstantGiven(): void
    {
        $id = $this->aPage('Instant', ['publish_at' => '2026-06-15 11:00:00']);
        $this->storeContent($id, 'fr_FR', ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00']);

        self::assertSame([$id], $this->idsMatching(['statuses' => [PageStatus::Published]]), 'An hour after the date: online.');
        self::assertSame([$id], $this->idsMatching(['statuses' => [PageStatus::Scheduled], 'now' => new \DateTimeImmutable('2026-06-15 10:59:59')]), 'One second before it: scheduled.');
        self::assertSame([], $this->idsMatching(['statuses' => [PageStatus::Published], 'now' => new \DateTimeImmutable('2026-06-15 10:59:59')]));
        self::assertSame([$id], $this->idsMatching(['statuses' => [PageStatus::Published], 'now' => new \DateTimeImmutable('2026-06-15 11:00:00')]), 'At the second: online.');
    }

    #[DataProvider('periods')]
    public function testEachDateKeepsItsPeriodBothDaysIncluded(PageDate $date): void
    {
        $columns = static fn (?string $day): array => match ($date) {
            PageDate::Modified => ['page' => ['updated_at' => $day], 'content' => null === $day ? null : ['published_at' => '2000-01-01 00:00:00', 'updated_at' => $day]],
            PageDate::Created => ['page' => ['created_at' => $day], 'content' => null],
            PageDate::Published => ['page' => [], 'content' => null === $day ? null : ['published_at' => $day, 'updated_at' => '2026-12-31 00:00:00']],
            PageDate::PublishOn => ['page' => ['publish_at' => $day], 'content' => null],
            PageDate::UnpublishOn => ['page' => ['unpublish_at' => $day], 'content' => null],
        };
        $ids = [];

        // A page with no such date is never in a period, whatever its bounds.
        foreach (['2026-01-31 23:59:59', '2026-02-01 00:00:00', '2026-02-10 23:59:59', '2026-02-11 00:00:00', null] as $day) {
            $page = $columns($day);
            $ids[$day ?? 'none'] = $this->aPage('Dated '.($day ?? 'none'), $page['page'] + ['updated_at' => '2026-12-31 00:00:00', 'created_at' => '2026-12-31 00:00:00']);

            if (null !== $page['content']) {
                $this->storeContent($ids[$day ?? 'none'], 'fr_FR', $page['content']);
            }
        }

        $from = new \DateTimeImmutable('2026-02-01');
        $to = new \DateTimeImmutable('2026-02-10');
        $inPeriod = fn (array $criteria): array => array_values(array_intersect($this->idsMatching(['date' => $date] + $criteria), $ids));

        self::assertSame([$ids['2026-02-01 00:00:00'], $ids['2026-02-10 23:59:59']], $inPeriod(['from' => $from, 'to' => $to]), 'Both days kept, to the last second of the last.');
        self::assertSame([$ids['2026-02-01 00:00:00'], $ids['2026-02-10 23:59:59'], $ids['2026-02-11 00:00:00']], $inPeriod(['from' => $from]));
        self::assertSame([$ids['2026-01-31 23:59:59'], $ids['2026-02-01 00:00:00'], $ids['2026-02-10 23:59:59']], $inPeriod(['to' => $to]));
        self::assertSame(2, $this->pageListRows()->countMatching('fr_FR', $this->criteria(['date' => $date, 'from' => $from, 'to' => $to, 'search' => 'Dated'])), 'The total follows the period.');
    }

    /**
     * @return iterable<string, array{PageDate}>
     */
    public static function periods(): iterable
    {
        foreach (PageDate::cases() as $date) {
            yield $date->value => [$date];
        }
    }

    public function testThePeriodOfTheLastChangeIsTheLatestOfThePageAndItsContent(): void
    {
        $contentLater = $this->aPage('Later content', ['updated_at' => '2026-02-05 10:00:00']);
        $this->storeContent($contentLater, 'fr_FR', ['published_at' => '2000-01-01 00:00:00', 'updated_at' => '2026-03-01 10:00:00']);
        $pageLater = $this->aPage('Later page', ['updated_at' => '2026-02-06 10:00:00']);
        $this->storeContent($pageLater, 'fr_FR', ['published_at' => '2000-01-01 00:00:00', 'updated_at' => '2026-01-01 10:00:00']);
        $noContent = $this->aPage('No content', ['updated_at' => '2026-02-07 10:00:00']);
        $otherLanguage = $this->aPage('Content in English', ['updated_at' => '2026-01-07 10:00:00']);
        $this->storeContent($otherLanguage, 'en_US', ['published_at' => '2000-01-01 00:00:00', 'updated_at' => '2026-02-08 10:00:00']);
        $criteria = ['date' => PageDate::Modified, 'from' => new \DateTimeImmutable('2026-02-01'), 'to' => new \DateTimeImmutable('2026-02-28')];

        self::assertSame([$noContent, $pageLater], $this->idsMatching($criteria + ['sort' => PageSort::Modified, 'descending' => true]), 'The content in the language counts, the one of another language does not.');
        self::assertSame([$contentLater], $this->idsMatching(['date' => PageDate::Modified, 'from' => new \DateTimeImmutable('2026-03-01'), 'to' => new \DateTimeImmutable('2026-03-01')]));
    }

    public function testTheTitleIsSortedAsTheColumnCollatesItAndAMissingOneComesLast(): void
    {
        $zebra = $this->aPage('Zèbre');
        $lower = $this->aPage('apple');
        $accentedEclair = $this->aPage('Éclair');
        $plainEclair = $this->aPage('eclair');
        $banana = $this->aPage('Banane');
        $spaced = $this->aPage('Pomme ');
        $plainApple = $this->aPage('pomme');
        $none = $this->storePage(['page_type' => self::LIST_TYPE]);
        $empty = $this->aPage('');

        // The order of the bytes would put Banane, Zèbre, apple, eclair, Éclair.
        self::assertSame([$lower, $banana, $accentedEclair, $plainEclair, $spaced, $plainApple, $zebra, $none, $empty], $this->idsMatching([]), 'No case, no accent, no space at the end; the id settles a tie.');
        self::assertSame([$zebra, $plainApple, $spaced, $plainEclair, $accentedEclair, $banana, $lower, $empty, $none], $this->idsMatching(['descending' => true]), 'Reversed, a missing title is still last, and the tie runs the other way.');
        self::assertSame($this->idsMatching([]), $this->idsMatching(['sort' => PageSort::Title]));
    }

    public function testTheDatesAreSortedWithTheIdSettlingATie(): void
    {
        $middle = $this->aPage('B', ['created_at' => '2026-02-02 00:00:00', 'updated_at' => '2026-03-01 00:00:00']);
        $oldest = $this->aPage('C', ['created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-04-01 00:00:00']);
        $newest = $this->aPage('A', ['created_at' => '2026-03-03 00:00:00', 'updated_at' => '2026-02-01 00:00:00']);
        $tied = $this->aPage('D', ['created_at' => '2026-02-02 00:00:00', 'updated_at' => '2026-03-01 00:00:00']);
        $this->storeContent($newest, 'fr_FR', ['published_at' => '2000-01-01 00:00:00', 'updated_at' => '2026-05-01 00:00:00']);
        $never = $this->aPage('E', ['created_at' => null, 'updated_at' => null]);

        self::assertSame([$oldest, $middle, $tied, $newest, $never], $this->idsMatching(['sort' => PageSort::Created]), 'A page with no date comes last.');
        self::assertSame([$newest, $tied, $middle, $oldest, $never], $this->idsMatching(['sort' => PageSort::Created, 'descending' => true]), 'And last again when reversed.');
        self::assertSame([$middle, $tied, $oldest, $newest, $never], $this->idsMatching(['sort' => PageSort::Modified]), 'The latest of the page and of its content in the language.');
        self::assertSame([$newest, $oldest, $tied, $middle, $never], $this->idsMatching(['sort' => PageSort::Modified, 'descending' => true]));
    }

    public function testAPageOfResultsIsCutWithTheTotalOfAll(): void
    {
        $ids = [];

        foreach (['E', 'D', 'C', 'B', 'A'] as $title) {
            $ids[$title] = $this->aPage($title);
        }

        $criteria = $this->criteria([]);

        self::assertSame([$ids['A'], $ids['B']], $this->idsOfListed($this->pageListRows()->matching('fr_FR', $criteria, 0, 2)));
        self::assertSame([$ids['C'], $ids['D']], $this->idsOfListed($this->pageListRows()->matching('fr_FR', $criteria, 2, 2)));
        self::assertSame([$ids['E']], $this->idsOfListed($this->pageListRows()->matching('fr_FR', $criteria, 4, 2)));
        self::assertSame([], $this->idsOfListed($this->pageListRows()->matching('fr_FR', $criteria, 6, 2)));
        self::assertSame(5, $this->pageListRows()->countMatching('fr_FR', $criteria), 'The total does not depend on the page.');
    }

    public function testTheContentsOfThePagesInTheLanguageGiveEveryColumn(): void
    {
        $id = $this->aPage('Contenu');
        $without = $this->aPage('Sans contenu');
        $english = $this->aPage('English content');
        $this->storeContent($id, 'fr_FR', [
            'draft_document' => '{"d":1}',
            'draft_html' => '<p>brouillon</p>',
            'published_document' => '{"p":1}',
            'published_html' => '<p>publié</p>',
            'published_at' => '2026-05-06 12:22:32',
            'draft_updated_by' => 5,
            'draft_version' => 3,
            'draft_provenance' => '{"s":"ai"}',
            'published_provenance' => '{"s":"human"}',
            'translated_from' => 'en_US',
            'source_fingerprint' => 'abc',
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-05-07 01:02:03',
        ]);
        $this->storeContent($id, 'en_US', ['draft_html' => '<p>draft</p>']);
        $this->storeContent($english, 'en_US', ['draft_html' => '<p>draft</p>']);
        $unasked = $this->aPage('Pas demandée');
        $this->storeContent($unasked, 'fr_FR', ['draft_html' => '<p>autre</p>']);

        $contents = $this->pageListRows()->contentsOf([$id, $without, $english, $id], 'fr_FR');

        self::assertSame([$id], array_keys($contents), 'A page with no content in the language is absent.');
        $content = $contents[$id];
        self::assertSame($id, $content->pageId);
        self::assertSame('fr_FR', $content->locale);
        self::assertSame(['{"d":1}', '<p>brouillon</p>', '{"p":1}', '<p>publié</p>', 5, 3, '{"s":"ai"}', '{"s":"human"}', 'en_US', 'abc'], [$content->draftDocument, $content->draftHtml, $content->publishedDocument, $content->publishedHtml, $content->draftUpdatedBy, $content->draftVersion, $content->draftProvenance, $content->publishedProvenance, $content->translatedFrom, $content->sourceFingerprint]);
        self::assertSame(['2026-05-06 12:22:32', '2026-01-02 03:04:05', '2026-05-07 01:02:03'], [$content->publishedAt?->format(StoredTime::FORMAT), $content->createdAt?->format(StoredTime::FORMAT), $content->updatedAt?->format(StoredTime::FORMAT)]);
        self::assertSame([$id, $english], array_keys($this->pageListRows()->contentsOf([$english, $id, $without], 'en_US')), 'In another language, the contents of that language.');
        self::assertSame([], $this->pageListRows()->contentsOf([], 'fr_FR'));
    }

    public function testThePagesWithNoTitleInTheLanguageFindOneInAnotherByLanguageCode(): void
    {
        $both = $this->storePage(['page_type' => self::LIST_TYPE]);
        $this->storeTexts($both, 'en_US', ['title' => 'English']);
        $this->storeTexts($both, 'de_DE', ['title' => 'Deutsch']);
        $reversed = $this->storePage(['page_type' => self::LIST_TYPE]);
        $this->storeTexts($reversed, 'de_DE', ['title' => 'Deutsch']);
        $this->storeTexts($reversed, 'en_US', ['title' => 'English']);
        $unasked = $this->storePage(['page_type' => self::LIST_TYPE]);
        $this->storeTexts($unasked, 'en_US', ['title' => 'Not asked']);
        $padded = $this->storePage(['page_type' => self::LIST_TYPE]);
        $this->storeTexts($padded, 'en_US', ['title' => '  Padded  ']);
        $blank = $this->storePage(['page_type' => self::LIST_TYPE]);
        $this->storeTexts($blank, 'en_US', ['title' => '   ']);
        $this->storeTexts($blank, 'it_IT', ['title' => 'Italiano']);
        $nowhere = $this->storePage(['page_type' => self::LIST_TYPE]);
        $this->storeTexts($nowhere, 'fr_FR', ['title' => 'Français']);
        $empty = $this->storePage(['page_type' => self::LIST_TYPE]);

        $titles = $this->pageListRows()->titlesInOtherLanguages([$both, $reversed, $padded, $blank, $nowhere, $empty, $both], 'fr_FR');

        self::assertSame([$both => 'Deutsch', $reversed => 'Deutsch', $padded => 'Padded', $blank => 'Italiano'], $titles, 'The first by language code, trimmed; a blank one is skipped; the language listed is not another.');
        self::assertSame([], $this->pageListRows()->titlesInOtherLanguages([], 'fr_FR'));
    }

    public function testTheTitlesOfTheAncestorsAreReadLevelByLevelTheBinIncluded(): void
    {
        $root = $this->storePage(['page_type' => self::LIST_TYPE]);
        $binned = $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $root, 'deleted_at' => '2026-01-01 00:00:00']);
        $middle = $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $binned]);
        $leaf = $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $middle]);
        $sibling = $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $middle]);
        $this->storeTexts($root, 'fr_FR', ['title' => 'Racine']);
        $this->storeTexts($binned, 'fr_FR', ['title' => 'Corbeille']);
        $this->storeTexts($middle, 'en_US', ['title' => 'Middle']);

        $above = $this->pageListRows()->ancestorTitles([$middle, 0], 'fr_FR');

        self::assertSame([$middle, $binned, $root], array_keys($above), 'The given pages and every page above, the root of the site and the pages that do not exist left out.');
        self::assertSame(['parent' => $binned, 'title' => null], $above[$middle], 'No title in the language.');
        self::assertSame(['parent' => $root, 'title' => 'Corbeille'], $above[$binned]);
        self::assertSame(['parent' => 0, 'title' => 'Racine'], $above[$root]);
        self::assertSame([$leaf, $middle, $binned, $root], array_keys($this->pageListRows()->ancestorTitles([$leaf, $leaf], 'fr_FR')));
        self::assertSame([$leaf, $sibling, $middle, $binned, $root], array_keys($this->pageListRows()->ancestorTitles([$sibling, $leaf], 'fr_FR')), 'A level by the id of its pages.');
        self::assertSame(['parent' => $binned, 'title' => 'Middle'], $this->pageListRows()->ancestorTitles([$middle], 'en_US')[$middle], 'The title of the language asked.');
        self::assertSame([], $this->pageListRows()->ancestorTitles([], 'fr_FR'));
        self::assertSame([], $this->pageListRows()->ancestorTitles([987654321], 'fr_FR'));
    }

    public function testACycleOfParentsEndsTheWalk(): void
    {
        $one = $this->storePage(['page_type' => self::LIST_TYPE]);
        $two = $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $one]);
        $this->moveUnder($one, $two);

        $above = $this->pageListRows()->ancestorTitles([$one], 'fr_FR');

        self::assertSame([$one, $two], array_keys($above));
    }

    /**
     * @param array<string, mixed> $columns
     */
    private function aPage(string $title, array $columns = []): int
    {
        $id = $this->storePage($columns + ['page_type' => self::LIST_TYPE]);
        $this->storeTexts($id, 'fr_FR', ['title' => $title]);

        return $id;
    }

    /**
     * @param array<string, mixed> $with
     */
    private function criteria(array $with): PageListCriteria
    {
        return new PageListCriteria(...($with + ['now' => new \DateTimeImmutable(self::NOW), 'pageType' => self::LIST_TYPE]));
    }

    /**
     * The ids the criteria keep, in the order the port gives them.
     *
     * @param array<string, mixed> $with
     *
     * @return list<int>
     */
    private function idsMatching(array $with, string $locale = 'fr_FR'): array
    {
        return $this->idsOfListed($this->pageListRows()->matching($locale, $this->criteria($with), 0, 1000));
    }

    /**
     * @param list<AdminListedPage> $listed
     *
     * @return list<int>
     */
    private function idsOfListed(array $listed): array
    {
        return array_map(static fn (AdminListedPage $row): int => $row->page->id, $listed);
    }
}

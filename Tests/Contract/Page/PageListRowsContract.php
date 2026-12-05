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

namespace OpenStudio\CmsBundle\Tests\Contract\Page;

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
     * An administrator account the host shows under this name, by its id.
     */
    abstract protected function anAuthor(string $name): int;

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
        $cases = self::stateCases();
        $pages = $this->storeStateCases($cases);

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

    public function testTheBinHoldsTheOrdinaryPagesBinnedTheLastFirstWithTheirTitle(): void
    {
        $live = $this->aPage('Vivante');
        $model = $this->aPage('Modèle jeté', ['model' => 1, 'deleted_at' => '2026-05-01 00:00:00']);
        $kind = $this->aPage('Contenu jeté', ['model' => 2, 'content_kind' => 'kind-contract', 'deleted_at' => '2026-05-01 00:00:00']);
        $old = $this->aPage('Éclair ancien', ['deleted_at' => '2026-01-01 08:00:00', 'parent' => $live]);
        $first = $this->aPage('Tarte', ['deleted_at' => '2026-02-01 10:00:00', 'created_by' => 3, 'updated_by' => 4]);
        $second = $this->aPage('Tarte aussi', ['deleted_at' => '2026-02-01 10:00:00']);
        $recent = $this->aPage('Zèbre', ['deleted_at' => '2026-03-01 09:30:00', 'parent' => $old]);
        $untitled = $this->storePage(['page_type' => self::LIST_TYPE, 'deleted_at' => '2026-02-15 00:00:00']);
        $english = $this->storePage(['page_type' => self::LIST_TYPE, 'deleted_at' => '2026-02-16 00:00:00']);
        $this->storeTexts($english, 'en_US', ['title' => 'Only English']);
        $mine = [$live, $model, $kind, $old, $first, $second, $recent, $untitled, $english];

        $binned = $this->only($this->idsOfListed($this->pageListRows()->binned('fr_FR')), $mine);

        self::assertSame([$recent, $english, $untitled, $second, $first, $old], $binned, 'The last binned first, the highest id on the same second; no live page, no model, no content of a kind.');

        $row = $this->pageListRows()->binned('fr_FR')[array_search($first, $this->idsOfListed($this->pageListRows()->binned('fr_FR')), true)];
        self::assertSame('Tarte', $row->texts->title);
        self::assertSame('fr_FR', $row->texts->locale);
        self::assertSame('2026-02-01 10:00:00', $row->page->deletedAt?->format(StoredTime::FORMAT));
        self::assertSame([3, 4, 0, self::LIST_TYPE], [$row->page->createdBy, $row->page->updatedBy, $row->page->parent, $row->page->pageType]);

        $byId = [];

        foreach ($this->pageListRows()->binned('fr_FR') as $listed) {
            $byId[$listed->page->id] = $listed;
        }

        self::assertNull($byId[$untitled]->texts->title, 'A page with no title in the language.');
        self::assertNull($byId[$english]->texts->title, 'No other language answers for it.');
        self::assertSame($old, $byId[$recent]->page->parent, 'The row says what its parent is: a page under a binned one is binned with it.');
        self::assertSame('Only English', $this->pageListRows()->binned('en_US')[array_search($english, $this->idsOfListed($this->pageListRows()->binned('en_US')), true)]->texts->title);
    }

    public function testASearchInTheBinReadsTheTitleOfTheLanguageWithNoCaseNorAccent(): void
    {
        $old = $this->aPage('Éclair ancien', ['deleted_at' => '2026-01-01 08:00:00']);
        $tart = $this->aPage('Tarte', ['deleted_at' => '2026-02-01 10:00:00']);
        $english = $this->storePage(['page_type' => self::LIST_TYPE, 'deleted_at' => '2026-02-16 00:00:00']);
        $this->storeTexts($english, 'en_US', ['title' => 'Eclair in English']);
        $live = $this->aPage('Éclair vivant');
        $mine = [$old, $tart, $english, $live];

        self::assertSame([$old], $this->only($this->idsOfListed($this->pageListRows()->binned('fr_FR', 'ECLAIR')), $mine), 'No case, no accent, the language listed, nothing live.');
        self::assertSame([$english], $this->only($this->idsOfListed($this->pageListRows()->binned('en_US', 'eclair')), $mine));
        self::assertSame([$tart, $old], $this->only($this->idsOfListed($this->pageListRows()->binned('fr_FR', 'r')), $mine), 'Part of the title, the last binned first.');
        self::assertSame([], $this->only($this->idsOfListed($this->pageListRows()->binned('fr_FR', 'introuvable')), $mine));
    }

    public function testThePagesInAndOutOfTheBinAreCountedWithNeitherTheModelsNorTheContentsOfAKind(): void
    {
        $live = $this->pageListRows()->countLive();
        $bin = $this->pageListRows()->countInTrash();

        $this->aPage('Vivante un');
        $this->aPage('Vivante deux', ['visible' => 0]);
        $this->aPage('Vivante trois');
        $this->aPage('Modèle', ['model' => 1]);
        $this->aPage('Contenu', ['model' => 2, 'content_kind' => 'kind-contract']);
        $this->aPage('Jetée un', ['deleted_at' => '2026-01-01 00:00:00']);
        $this->aPage('Jetée deux', ['deleted_at' => '2026-01-02 00:00:00']);
        $this->aPage('Modèle jeté', ['model' => 1, 'deleted_at' => '2026-01-01 00:00:00']);
        $this->aPage('Contenu jeté', ['model' => 2, 'content_kind' => 'kind-contract', 'deleted_at' => '2026-01-01 00:00:00']);

        self::assertSame(3, $this->pageListRows()->countLive() - $live, 'Out of the bin, hidden or not; no model, no content of a kind.');
        self::assertSame(2, $this->pageListRows()->countInTrash() - $bin, 'In the bin; no model, no content of a kind.');
    }

    public function testTheFiveStatesAreCountedAtOnceForTheLanguageAtTheInstantGiven(): void
    {
        $cases = self::stateCases();
        $instants = [new \DateTimeImmutable(self::NOW), new \DateTimeImmutable('2026-06-15 12:00:01')];
        $before = [];

        foreach ($instants as $index => $instant) {
            foreach (['fr_FR', 'en_US'] as $locale) {
                $before[$index][$locale] = $this->pageListRows()->statusCounts($locale, $instant);
            }
        }

        $pages = $this->storeStateCases($cases);
        // Neither the bin nor a model is counted, whatever its state.
        foreach (['deleted_at' => '2026-01-01 00:00:00', 'model' => 1] as $column => $value) {
            $other = $this->aPage('Publiée hors compte '.$column, [$column => $value]);
            $this->storeContent($other, 'fr_FR', ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00']);
            $this->storeContent($other, 'en_US', ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00']);
        }

        $listed = [];

        foreach ($this->pageListRows()->matching('fr_FR', $this->criteria([]), 0, 1000) as $row) {
            $listed[$row->page->id] = $row->page;
        }

        foreach ($instants as $index => $instant) {
            foreach (['fr_FR', 'en_US'] as $locale) {
                $contents = $this->pageListRows()->contentsOf(array_values($pages), $locale);
                $expected = array_fill_keys(array_map(static fn (PageStatus $status): string => $status->value, PageStatus::cases()), 0);

                foreach ($pages as $id) {
                    ++$expected[PageStatus::resolve($listed[$id], $contents[$id] ?? null, $instant)->value];
                }

                $after = $this->pageListRows()->statusCounts($locale, $instant);
                $delta = [];

                foreach ($after as $state => $count) {
                    $delta[$state] = $count - $before[$index][$locale][$state];
                }

                self::assertSame(array_map(static fn (PageStatus $status): string => $status->value, PageStatus::cases()), array_keys($after), 'Every state is there.');
                self::assertSame($expected, $delta, $locale.' at '.$instant->format(StoredTime::FORMAT));
            }
        }
    }

    public function testThePagesUnderEachPageAreCountedWithNeitherTheBinNorTheModelsNorTheContentsOfAKind(): void
    {
        $before = $this->pageListRows()->childCounts();
        $early = $this->aPage('Née avant ses parents');
        $parent = $this->aPage('Parent');
        $other = $this->aPage('Autre parent');
        $this->moveUnder($early, $other);
        $leaf = $this->aPage('Feuille', ['parent' => $parent]);
        $this->aPage('Deuxième', ['parent' => $parent, 'visible' => 0]);
        $this->aPage('Troisième', ['parent' => $parent]);
        $this->aPage('Jetée', ['parent' => $parent, 'deleted_at' => '2026-01-01 00:00:00']);
        $this->aPage('Modèle', ['parent' => $parent, 'model' => 1]);
        $this->aPage('Contenu', ['parent' => $parent, 'model' => 2, 'content_kind' => 'kind-contract']);
        $this->aPage('Sous une autre', ['parent' => $other]);
        $this->aPage('Sous le modèle seul', ['parent' => $leaf, 'model' => 1]);

        $after = $this->pageListRows()->childCounts();

        self::assertSame(3, $after[$parent], 'The live ordinary pages under it.');
        self::assertSame(2, $after[$other]);
        self::assertArrayNotHasKey($leaf, $after, 'A page with nobody live under it is absent.');
        self::assertSame(2, $after[0] - ($before[0] ?? 0), 'The root of the site is the parent 0.');
        $keys = array_keys($after);
        sort($keys);
        self::assertSame($keys, array_keys($after), 'By parent.');
    }

    public function testTheAuthorsAreTheAccountsByNameThenTheOnesGoneByIdForLivePagesOnly(): void
    {
        $zoe = $this->anAuthor('Zoé');
        $alice = $this->anAuthor('alice');
        $eclair = $this->anAuthor('Éclair');
        $ada = $this->anAuthor('Ada');
        $binnedOnly = $this->anAuthor('Aaron jeté');
        $modelOnly = $this->anAuthor('Aaron modèle');
        $gone = 2000000000 + random_int(0, 99999) * 2;
        foreach ([$zoe, $zoe, $alice, $eclair, $ada, $gone + 1, $gone] as $author) {
            $this->aPage('Écrite par '.$author, ['updated_by' => $author]);
        }
        $this->aPage('Jetée', ['updated_by' => $binnedOnly, 'deleted_at' => '2026-01-01 00:00:00']);
        $this->aPage('Modèle', ['updated_by' => $modelOnly, 'model' => 1]);
        $this->aPage('Contenu', ['updated_by' => $modelOnly, 'model' => 2, 'content_kind' => 'kind-contract']);
        $this->aPage('Sans auteur');
        $mine = [0, $zoe, $alice, $eclair, $ada, $binnedOnly, $modelOnly, $gone, $gone + 1];

        $authors = array_filter($this->pageListRows()->authors(), static fn (int $id): bool => \in_array($id, $mine, true), \ARRAY_FILTER_USE_KEY);

        self::assertSame([$ada => 'Ada', $alice => 'alice', $eclair => 'Éclair', $zoe => 'Zoé', $gone => null, $gone + 1 => null], $authors, 'The accounts by name as the column sorts them (a byte order puts Zoé before alice), once each; the accounts gone last, by id; no page in the bin, no model.');
    }

    public function testThePagesOfATagAreAllOfThemTheBinAndTheModelsIncludedByParentThenPositionThenId(): void
    {
        $tag = $this->aTag();
        $other = $this->aTag();
        $this->aPage('Autre étiquette', ['tag_id' => $other]);
        $parent = $this->aPage('Parent');
        $late = $this->aPage('Tardive', ['parent' => $parent, 'position' => 2, 'tag_id' => $tag]);
        $early = $this->aPage('Précoce', ['parent' => $parent, 'position' => 1, 'tag_id' => $tag]);
        $tied = $this->aPage('Égale', ['parent' => $parent, 'position' => 1, 'tag_id' => $tag]);
        $root = $this->aPage('Racine', ['position' => 5, 'tag_id' => $tag]);
        $binned = $this->aPage('Jetée', ['position' => 1, 'tag_id' => $tag, 'deleted_at' => '2026-01-01 00:00:00']);
        $model = $this->aPage('Modèle', ['position' => 9, 'tag_id' => $tag, 'model' => 1]);
        $this->aPage('Sans étiquette');

        self::assertSame([$binned, $root, $model, $early, $tied, $late], $this->pageListRows()->idsOfTag($tag));
        self::assertSame([], $this->pageListRows()->idsOfTag(987654321));
        self::assertSame([$tag => 6, $other => 1], array_intersect_key($this->pageListRows()->countsByTag(), [$tag => 0, $other => 0]), 'The bin and the models count.');
        self::assertArrayNotHasKey(0, $this->pageListRows()->countsByTag(), 'A page with no tag is not counted.');
    }

    public function testThePagesOfATypeAreTheBinIncludedAndNeitherTheModelsNorTheContentsOfAKind(): void
    {
        $before = $this->pageListRows()->countsByType();
        $first = $this->storePage(['page_type' => 'counted-type']);
        $binned = $this->storePage(['page_type' => 'counted-type', 'deleted_at' => '2026-01-01 00:00:00']);
        $second = $this->storePage(['page_type' => 'counted-type', 'parent' => $first]);
        $this->storePage(['page_type' => 'counted-type', 'model' => 1]);
        $this->storePage(['page_type' => 'counted-type', 'model' => 2, 'content_kind' => 'kind-contract']);
        $this->storePage(['page_type' => 'counted-other']);
        $this->storePage(['page_type' => 'Zz-counted']);
        $this->storePage(['page_type' => 'aa-counted']);

        self::assertSame([$first, $binned, $second], $this->pageListRows()->idsOfType('counted-type'), 'By id.');
        self::assertSame([$first, $binned, $second], $this->pageListRows()->idsOfType('COUNTED-TYPE'), 'A code is compared as the column compares it: no case.');
        self::assertSame([], $this->pageListRows()->idsOfType('counted-unknown'));
        $after = $this->pageListRows()->countsByType();
        self::assertSame(3, $after['counted-type'] - ($before['counted-type'] ?? 0));
        self::assertSame(1, $after['counted-other'] - ($before['counted-other'] ?? 0));
        self::assertSame(['aa-counted', 'counted-other', 'counted-type', 'Zz-counted'], array_values(array_filter(array_keys($after), static fn (int|string $code): bool => \in_array(strtolower((string) $code), ['aa-counted', 'counted-other', 'counted-type', 'zz-counted'], true))), 'By code as the column sorts them: no case (a byte order puts Zz-counted first).');
    }

    public function testTheModelOfEachTypeIsTheLowestOutOfTheBinAndNotAContentOfAKind(): void
    {
        $this->storePage(['page_type' => 'modelled-type', 'model' => 2, 'content_kind' => 'kind-contract']);
        $this->storePage(['page_type' => 'modelled-type']);
        $lowest = $this->storePage(['page_type' => 'modelled-type', 'model' => 1]);
        $this->storePage(['page_type' => 'modelled-type', 'model' => 1]);
        $this->storePage(['page_type' => 'modelled-binned', 'model' => 1, 'deleted_at' => '2026-01-01 00:00:00']);

        $models = $this->pageListRows()->modelIdsByType();

        self::assertSame($lowest, $models['modelled-type']);
        self::assertArrayNotHasKey('modelled-binned', $models, 'A model in the bin is none.');
    }

    /**
     * A page for each way of being in a state: its columns, its content in French (false: a content in English only, null:
     * none) and the state it is in at NOW.
     *
     * @return array<string, array{array<string, int|string|null>, array<string, int|string|null>|false|null, PageStatus}>
     */
    private static function stateCases(): array
    {
        return [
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
    }

    /**
     * @param array<string, array{array<string, int|string|null>, array<string, int|string|null>|false|null, PageStatus}> $cases
     *
     * @return array<string, int> the page of each case
     */
    private function storeStateCases(array $cases): array
    {
        $pages = [];

        foreach ($cases as $name => [$columns, $content]) {
            $pages[$name] = $this->aPage($name, $columns);

            if (false === $content) {
                $this->storeContent($pages[$name], 'en_US', ['published_at' => '2026-06-01 10:00:00', 'updated_at' => '2026-06-01 10:00:00']);
            } elseif (null !== $content) {
                $this->storeContent($pages[$name], 'fr_FR', $content);
            }
        }

        return $pages;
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

    /**
     * The ids of the list that are among those of the case, in the order of the list: a site holds other pages.
     *
     * @param list<int> $ids
     * @param list<int> $mine
     *
     * @return list<int>
     */
    private function only(array $ids, array $mine): array
    {
        return array_values(array_filter($ids, static fn (int $id): bool => \in_array($id, $mine, true)));
    }
}

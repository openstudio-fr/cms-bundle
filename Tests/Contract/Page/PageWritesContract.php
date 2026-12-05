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

use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\PagePlace;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSettings;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;

/**
 * What every implementation of the writes of PageRows does, whatever it stores them in: the page added and set, its
 * texts replaced a language at a time, the slug, the positions, the visibility, the tag, the bin, the purge, the
 * author. Dates come from the clock of the core (the case uses ClockSensitiveTrait of symfony/clock) and are
 * stamped to the second; a gesture on a page that does not exist writes nothing.
 *
 * Played with PageRowsContract, which brings the abstract set-up (`pageRows()`, `aTag()`). Texts are compared with
 * `assertSame`.
 */
trait PageWritesContract
{
    private const string FIRST = '2026-06-01 10:00:00';

    private const string SECOND = '2026-06-02 11:30:45';

    public function testAddedPageReadsBackWithItsColumnsAndTheDatesOfTheClock(): void
    {
        self::mockTime(self::FIRST);
        $tag = $this->aTag();
        $id = $this->pageRows()->create(new NewPage(
            parent: 7,
            position: 3,
            visible: 0,
            pageType: 'article',
            model: 1,
            contentKind: 'zone',
            titleBand: 0,
            fields: '{"a":1}',
            imageId: 12,
            tagId: $tag,
            publishAt: new \DateTimeImmutable('2026-03-04 10:20:30'),
            unpublishAt: new \DateTimeImmutable('2026-04-05 11:21:31'),
            createdBy: 4,
        ));

        $page = $this->pageRows()->find($id);

        self::assertNotNull($page);
        self::assertSame([7, 3, 0, 'article', 1, 'zone', 0, '{"a":1}', 12, $tag, 4, 4], [
            $page->parent, $page->position, $page->visible, $page->pageType, $page->model, $page->contentKind, $page->titleBand,
            $page->fields, $page->imageId, $page->tagId, $page->createdBy, $page->updatedBy,
        ]);
        self::assertEquals(new \DateTimeImmutable('2026-03-04 10:20:30'), $page->publishAt);
        self::assertEquals(new \DateTimeImmutable('2026-04-05 11:21:31'), $page->unpublishAt);
        self::assertNull($page->deletedAt);
        self::assertEquals(new \DateTimeImmutable(self::FIRST), $page->createdAt);
        self::assertEquals(new \DateTimeImmutable(self::FIRST), $page->updatedAt);
    }

    public function testAPageAddedWithNothingTakesTheDefaultsOfTheTable(): void
    {
        $page = $this->pageRows()->find($this->pageRows()->create(new NewPage()));

        self::assertNotNull($page);
        self::assertSame([0, 0, 1, 'default', 0, null, 1, null, null, null, null, null], [
            $page->parent, $page->position, $page->visible, $page->pageType, $page->model, $page->contentKind, $page->titleBand,
            $page->fields, $page->imageId, $page->tagId, $page->createdBy, $page->updatedBy,
        ]);
        self::assertNull($page->publishAt);
        self::assertNull($page->unpublishAt);
    }

    public function testTwoPagesAddedHaveTwoIds(): void
    {
        self::assertNotSame($this->pageRows()->create(new NewPage()), $this->pageRows()->create(new NewPage()));
    }

    public function testSettingsAreWrittenAsGivenAndWhatIsNotASettingIsKept(): void
    {
        self::mockTime(self::FIRST);
        $tag = $this->aTag();
        $id = $this->pageRows()->create(new NewPage(parent: 1, position: 9, model: 1, contentKind: 'zone', createdBy: 4));
        self::mockTime('2026-06-01 12:00:00');
        $this->pageRows()->moveToBin([$id], 4);

        self::mockTime(self::SECOND);
        $this->pageRows()->saveSettings($id, new PageSettings(
            parent: 2,
            pageType: 'recipe',
            visible: 0,
            titleBand: 0,
            fields: '{"b":2}',
            imageId: 21,
            tagId: $tag,
            publishAt: new \DateTimeImmutable('2026-07-08 09:10:11'),
            unpublishAt: new \DateTimeImmutable('2026-08-09 10:11:12'),
            changedBy: 5,
        ));

        $page = $this->pageRows()->find($id);

        self::assertNotNull($page);
        self::assertSame([2, 'recipe', 0, 0, '{"b":2}', 21, $tag, 5], [$page->parent, $page->pageType, $page->visible, $page->titleBand, $page->fields, $page->imageId, $page->tagId, $page->updatedBy]);
        self::assertEquals(new \DateTimeImmutable('2026-07-08 09:10:11'), $page->publishAt);
        self::assertEquals(new \DateTimeImmutable('2026-08-09 10:11:12'), $page->unpublishAt);
        // Not settings: the position, the model, the kind, the creation.
        self::assertSame([9, 1, 'zone', 4], [$page->position, $page->model, $page->contentKind, $page->createdBy]);
        self::assertEquals(new \DateTimeImmutable(self::FIRST), $page->createdAt);
        self::assertEquals(new \DateTimeImmutable(self::SECOND), $page->updatedAt);
        self::assertEquals(new \DateTimeImmutable('2026-06-01 12:00:00'), $page->deletedAt, 'The bin is not a setting.');
    }

    public function testSettingsWrittenNullClearTheColumnsThatTakeNone(): void
    {
        $id = $this->pageRows()->create(new NewPage(fields: '{"a":1}', imageId: 3, tagId: $this->aTag(), publishAt: new \DateTimeImmutable('2026-03-04 10:20:30'), unpublishAt: new \DateTimeImmutable('2026-04-05 10:20:30')));

        $this->pageRows()->saveSettings($id, new PageSettings(0, 'default', 1, 1, null, null, null, null, null, null));

        $page = $this->pageRows()->find($id);

        self::assertNotNull($page);
        self::assertSame([null, null, null, null], [$page->fields, $page->imageId, $page->tagId, $page->updatedBy]);
        self::assertNull($page->publishAt);
        self::assertNull($page->unpublishAt);
    }

    public function testSettingsOfAPageThatDoesNotExistWriteNothing(): void
    {
        $before = $this->pageRows()->count();

        $this->pageRows()->saveSettings(987654, new PageSettings(0, 'default', 1, 1, null, null, null, null, null, null));

        self::assertNull($this->pageRows()->find(987654));
        self::assertSame($before, $this->pageRows()->count());
    }

    public function testTheFieldsAreWrittenAndNothingElseOfThePageMoves(): void
    {
        self::mockTime(self::FIRST);
        $id = $this->pageRows()->create(new NewPage(pageType: 'recipe', visible: 0, fields: '{"a":1}', imageId: 3, createdBy: 4));

        self::mockTime(self::SECOND);
        $this->pageRows()->writeFields($id, '{"b":2}', 6);

        $page = $this->pageRows()->find($id);
        self::assertSame(['{"b":2}', 6, 4, 'recipe', 0, 3], [$page?->fields, $page?->updatedBy, $page?->createdBy, $page?->pageType, $page?->visible, $page?->imageId]);
        self::assertEquals(new \DateTimeImmutable(self::SECOND), $page->updatedAt);

        $this->pageRows()->writeFields($id, null, 6);

        self::assertNull($this->pageRows()->find($id)?->fields);

        $this->pageRows()->writeFields(987654, '{"c":3}', 6);

        self::assertNull($this->pageRows()->find(987654));
    }

    public function testTextsAreAddedInALanguageWithEveryColumn(): void
    {
        self::mockTime(self::FIRST);
        $id = $this->pageRows()->create(new NewPage(createdBy: 4));

        self::mockTime(self::SECOND);
        $this->pageRows()->writeTexts($id, new StoredPageTexts('fr_FR', 'Titre', 'titre', 'a/b.html', 'Résumé', '<p>D</p>', 'MT', 'MD', 'OT', 'OD', 33, 'summary', 'https://example.test/x', 1, 0, '{"c":3}'), 6);

        self::assertSame(['Titre', 'titre', 'a/b.html', 'Résumé', '<p>D</p>', 'MT', 'MD', 'OT', 'OD', 33, 'summary', 'https://example.test/x', 1, 0, '{"c":3}'], $this->columnsOf($this->pageRows()->textsIn($id, 'fr_FR')));
        // The page changed: the author and the date are the ones of this write, the creation is kept.
        $page = $this->pageRows()->find($id);
        self::assertSame([4, 6], [$page?->createdBy, $page?->updatedBy]);
        self::assertEquals(new \DateTimeImmutable(self::FIRST), $page->createdAt);
        self::assertEquals(new \DateTimeImmutable(self::SECOND), $page->updatedAt);
    }

    public function testWritingTextsAgainReplacesWhatTheLanguageHeldAndLeavesTheOthers(): void
    {
        $id = $this->pageRows()->create(new NewPage());
        $this->pageRows()->writeTexts($id, new StoredPageTexts('fr_FR', 'Titre', 'slug', 'fixe', 'Résumé', 'Desc', 'MT', 'MD', 'OT', 'OD', 5, 'summary', 'https://example.test/', 1, 1, '{"a":1}'), null);
        $this->pageRows()->writeTexts($id, new StoredPageTexts('en_US', 'Title', noindex: 0, nofollow: 1), null);

        $this->pageRows()->writeTexts($id, new StoredPageTexts('fr_FR', 'Autre'), null);

        self::assertSame([0, 1], [$this->pageRows()->textsIn($id, 'en_US')->noindex, $this->pageRows()->textsIn($id, 'en_US')->nofollow]);

        self::assertSame(['Autre', null, null, null, null, null, null, null, null, null, null, null, 0, 0, null], $this->columnsOf($this->pageRows()->textsIn($id, 'fr_FR')));
        self::assertSame('Title', $this->pageRows()->textsIn($id, 'en_US')->title);
    }

    public function testTextsOfAPageThatDoesNotExistAreStoredNowhere(): void
    {
        $this->pageRows()->writeTexts(987654, new StoredPageTexts('fr_FR', 'Orphan'), 6);

        self::assertNull($this->pageRows()->textsIn(987654, 'fr_FR')->title);
    }

    public function testTheSlugAloneIsWrittenAndTheRestOfTheLanguageAndOfThePageIsKept(): void
    {
        self::mockTime(self::FIRST);
        $id = $this->pageRows()->create(new NewPage(createdBy: 4));
        $this->pageRows()->writeTexts($id, new StoredPageTexts('fr_FR', 'Titre', 'ancien', 'a/b.html', 'Résumé', 'Desc', 'MT', 'MD', 'OT', 'OD', 33, 'summary', 'https://example.test/x', 1, 1, '{"c":3}'), 4);

        self::mockTime(self::SECOND);
        $this->pageRows()->writeSlug($id, 'fr_FR', 'nouveau');

        self::assertSame(['Titre', 'nouveau', 'a/b.html', 'Résumé', 'Desc', 'MT', 'MD', 'OT', 'OD', 33, 'summary', 'https://example.test/x', 1, 1, '{"c":3}'], $this->columnsOf($this->pageRows()->textsIn($id, 'fr_FR')));
        self::assertSame('fr_FR', $this->pageRows()->textsIn($id, 'fr_FR')->locale);
        self::assertEquals(new \DateTimeImmutable(self::FIRST), $this->pageRows()->find($id)?->updatedAt);
    }

    public function testASlugInALanguageWithNoRowAddsTheRowWithTheDefaults(): void
    {
        $id = $this->pageRows()->create(new NewPage());

        $this->pageRows()->writeSlug($id, 'en_US', 'first');

        self::assertSame([null, 'first', null, null, null, null, null, null, null, null, null, null, 0, 0, null], $this->columnsOf($this->pageRows()->textsIn($id, 'en_US')));
        self::assertSame('en_US', $this->pageRows()->textsIn($id, 'en_US')->locale);

        $this->pageRows()->writeSlug(987654, 'en_US', 'nobody');

        self::assertNull($this->pageRows()->textsIn(987654, 'en_US')->slug);
    }

    public function testPlacesAreWrittenAndOnlyThePagesGivenAreStamped(): void
    {
        self::mockTime(self::FIRST);
        $a = $this->pageRows()->create(new NewPage(parent: 1, position: 1, createdBy: 4));
        $b = $this->pageRows()->create(new NewPage(parent: 1, position: 2, createdBy: 4));
        $c = $this->pageRows()->create(new NewPage(parent: 1, position: 3, createdBy: 4));

        self::mockTime(self::SECOND);
        $this->pageRows()->arrange([new PagePlace($a, 1, 2), new PagePlace($b, 8, 1)], 6);

        $pages = array_map(fn (int $id) => $this->pageRows()->find($id), [$a, $b, $c]);
        self::assertSame([[1, 2, 6], [8, 1, 6], [1, 3, 4]], array_map(static fn ($page): array => [$page?->parent, $page?->position, $page?->updatedBy], $pages));
        self::assertEquals(new \DateTimeImmutable(self::SECOND), $pages[0]?->updatedAt);
        self::assertEquals(new \DateTimeImmutable(self::SECOND), $pages[1]?->updatedAt);
        self::assertEquals(new \DateTimeImmutable(self::FIRST), $pages[2]?->updatedAt);
    }

    public function testVisibilityIsSetForThePagesGivenOnly(): void
    {
        self::mockTime(self::FIRST);
        $a = $this->pageRows()->create(new NewPage(visible: 1, createdBy: 4));
        $b = $this->pageRows()->create(new NewPage(visible: 1, createdBy: 4));
        $c = $this->pageRows()->create(new NewPage(visible: 1, createdBy: 4));

        self::mockTime(self::SECOND);
        $this->pageRows()->setVisibility([$a, $b], false, 6);

        self::assertSame([0, 0, 1], array_map(fn (int $id): ?int => $this->pageRows()->find($id)?->visible, [$a, $b, $c]));
        self::assertSame([6, 6, 4], array_map(fn (int $id): ?int => $this->pageRows()->find($id)?->updatedBy, [$a, $b, $c]));
        self::assertEquals(new \DateTimeImmutable(self::SECOND), $this->pageRows()->find($a)?->updatedAt);
        self::assertEquals(new \DateTimeImmutable(self::FIRST), $this->pageRows()->find($c)?->updatedAt);

        $this->pageRows()->setVisibility([$a], true, 6);

        self::assertSame(1, $this->pageRows()->find($a)?->visible);
    }

    public function testATagIsGivenToThePagesAndTakenOffThem(): void
    {
        self::mockTime(self::FIRST);
        $tag = $this->aTag();
        $a = $this->pageRows()->create(new NewPage(createdBy: 4));
        $b = $this->pageRows()->create(new NewPage(tagId: $tag, createdBy: 4));
        $c = $this->pageRows()->create(new NewPage(createdBy: 4));

        self::mockTime(self::SECOND);
        $this->pageRows()->setTag([$a, $b], $tag, 6);

        self::assertSame([$tag, $tag, null], array_map(fn (int $id): ?int => $this->pageRows()->find($id)?->tagId, [$a, $b, $c]));
        self::assertSame([6, 6, 4], array_map(fn (int $id): ?int => $this->pageRows()->find($id)?->updatedBy, [$a, $b, $c]));
        self::assertEquals(new \DateTimeImmutable(self::SECOND), $this->pageRows()->find($a)?->updatedAt);
        self::assertEquals(new \DateTimeImmutable(self::FIRST), $this->pageRows()->find($c)?->updatedAt);

        $this->pageRows()->setTag([$a], null, 6);

        self::assertSame([null, $tag], [$this->pageRows()->find($a)?->tagId, $this->pageRows()->find($b)?->tagId]);
    }

    public function testNoPageGivenWritesNothingAndPagesThatDoNotExistAreLeftOut(): void
    {
        $a = $this->pageRows()->create(new NewPage(visible: 1));

        $this->pageRows()->setVisibility([], false, 6);
        $this->pageRows()->setTag([], $this->aTag(), 6);
        $this->pageRows()->moveToBin([], 6);
        $this->pageRows()->restore([], 6);
        $this->pageRows()->purge([]);
        $this->pageRows()->signAs([], 6);
        $this->pageRows()->arrange([], 6);

        self::assertSame([1, null], [$this->pageRows()->find($a)?->visible, $this->pageRows()->find($a)?->deletedAt]);

        $this->pageRows()->setVisibility([$a, 987654], false, 6);

        self::assertSame(0, $this->pageRows()->find($a)?->visible);
        self::assertNull($this->pageRows()->find(987654));
    }

    public function testPagesGoToTheBinTogetherAtTheInstantOfTheClockAndComeBack(): void
    {
        self::mockTime(self::FIRST);
        $a = $this->pageRows()->create(new NewPage(createdBy: 4));
        $b = $this->pageRows()->create(new NewPage(createdBy: 4));
        $c = $this->pageRows()->create(new NewPage(createdBy: 4));

        self::mockTime(self::SECOND);
        $this->pageRows()->moveToBin([$a, $b], 6);

        foreach ([$a, $b] as $id) {
            $page = $this->pageRows()->find($id);
            self::assertEquals(new \DateTimeImmutable(self::SECOND), $page?->deletedAt);
            self::assertEquals(new \DateTimeImmutable(self::SECOND), $page->updatedAt);
            self::assertSame(6, $page->updatedBy);
        }

        self::assertNull($this->pageRows()->find($c)?->deletedAt);
        self::assertSame(4, $this->pageRows()->find($c)->updatedBy);

        self::mockTime('2026-06-03 08:00:00');
        $this->pageRows()->restore([$a], 7);

        self::assertNull($this->pageRows()->find($a)?->deletedAt);
        self::assertSame(7, $this->pageRows()->find($a)->updatedBy);
        self::assertEquals(new \DateTimeImmutable('2026-06-03 08:00:00'), $this->pageRows()->find($a)->updatedAt);
        self::assertEquals(new \DateTimeImmutable(self::SECOND), $this->pageRows()->find($b)?->deletedAt);
    }

    public function testPurgedPagesAreGoneWithTheirTextsAndTheOthersStay(): void
    {
        $a = $this->pageRows()->create(new NewPage());
        $b = $this->pageRows()->create(new NewPage());
        $this->pageRows()->writeTexts($a, new StoredPageTexts('fr_FR', 'Gone'), null);
        $this->pageRows()->writeTexts($b, new StoredPageTexts('fr_FR', 'Kept'), null);

        $this->pageRows()->purge([$a]);

        self::assertNull($this->pageRows()->find($a));
        self::assertNull($this->pageRows()->textsIn($a, 'fr_FR')->title);
        self::assertNotNull($this->pageRows()->find($b));
        self::assertSame('Kept', $this->pageRows()->textsIn($b, 'fr_FR')->title);
    }

    public function testSigningAPageMovesTheAuthorAndNothingElse(): void
    {
        self::mockTime(self::FIRST);
        $id = $this->pageRows()->create(new NewPage(visible: 0, createdBy: 4));

        self::mockTime(self::SECOND);
        $this->pageRows()->signAs([$id], 9);

        $page = $this->pageRows()->find($id);
        self::assertSame([9, 4, 0], [$page?->updatedBy, $page?->createdBy, $page?->visible]);
        self::assertEquals(new \DateTimeImmutable(self::FIRST), $page->updatedAt);

        $this->pageRows()->signAs([$id], null);

        self::assertNull($this->pageRows()->find($id)?->updatedBy);
    }

    public function testThePagesAreCountedTheBinAndTheModelsIncluded(): void
    {
        $before = $this->pageRows()->count();
        $this->pageRows()->create(new NewPage());
        $this->pageRows()->moveToBin([$this->pageRows()->create(new NewPage())], null);
        $this->pageRows()->create(new NewPage(model: 1));

        self::assertSame($before + 3, $this->pageRows()->count());
    }

    public function testTheOrdinaryChildrenOfAParentComeInTheOrderOfTheTree(): void
    {
        $parent = $this->pageRows()->create(new NewPage());
        $late = $this->pageRows()->create(new NewPage(parent: $parent, position: 5));
        $tieSecond = $this->pageRows()->create(new NewPage(parent: $parent, position: 2));
        $tieFirst = $this->pageRows()->create(new NewPage(parent: $parent, position: 2));
        $binned = $this->pageRows()->create(new NewPage(parent: $parent, position: 1));
        $this->pageRows()->moveToBin([$binned], null);
        $this->pageRows()->create(new NewPage(parent: $parent, position: 0, model: 1));
        $this->pageRows()->create(new NewPage(parent: $late, position: 0));

        $children = $this->pageRows()->ordinaryChildrenOf($parent);

        self::assertSame([$tieSecond, $tieFirst, $late], array_map(static fn ($page): int => $page->id, $children));
        self::assertSame([2, 2, 5], array_map(static fn ($page): int => $page->position, $children));
    }

    public function testTheChildrenOfAParentLeaveTheBinOutWhenAskedTo(): void
    {
        $parent = $this->pageRows()->create(new NewPage());
        $kept = $this->pageRows()->create(new NewPage(parent: $parent));
        $binned = $this->pageRows()->create(new NewPage(parent: $parent));
        $this->pageRows()->moveToBin([$binned], null);

        self::assertSame([$kept, $binned], $this->pageRows()->childrenOf([$parent]));
        self::assertSame([$kept], $this->pageRows()->childrenOf([$parent], inBin: false));
    }

    public function testThePagesBinnedBeforeAMomentAreTheOldestFirstAndTheMomentItselfIsNotBefore(): void
    {
        $a = $this->pageRows()->create(new NewPage());
        $b = $this->pageRows()->create(new NewPage());
        $c = $this->pageRows()->create(new NewPage());
        $d = $this->pageRows()->create(new NewPage());
        self::mockTime('2026-06-02 10:00:00');
        $this->pageRows()->moveToBin([$a], null);
        self::mockTime('2026-06-01 10:00:00');
        $this->pageRows()->moveToBin([$c, $b], null);
        self::mockTime('2026-06-03 10:00:00');
        $this->pageRows()->moveToBin([$d], null);

        $before = fn (string $moment): array => array_map(static fn ($page): int => $page->id, $this->pageRows()->binnedBefore(new \DateTimeImmutable($moment)));

        // The oldest first, the pages binned together by id.
        self::assertSame([$b, $c, $a], $before('2026-06-03 10:00:00'));
        self::assertSame([$b, $c], $before('2026-06-02 10:00:00'));
        self::assertSame([], $before('2026-06-01 10:00:00'));
        // A moment is cut to the second, as the dates are stored.
        self::assertSame([$b, $c], $before('2026-06-02 10:00:00.5'));
    }

    public function testTheModelsOfAPageTypeAreFoundTheBinIncluded(): void
    {
        $model = $this->pageRows()->create(new NewPage(pageType: 'recipe-model', model: 1));
        $binned = $this->pageRows()->create(new NewPage(pageType: 'recipe-model', model: 1));
        $this->pageRows()->moveToBin([$binned], null);
        $this->pageRows()->create(new NewPage(pageType: 'recipe-model'));
        $this->pageRows()->create(new NewPage(pageType: 'other-model', model: 1));

        self::assertSame([$model, $binned], $this->pageRows()->modelsOf('recipe-model'));
        self::assertSame([], $this->pageRows()->modelsOf('nobody'));
    }

    public function testTheIdsOutOfTheBinAreFilteredByTheModelTheWayTheCommandsAndTheRegenerationAskForThem(): void
    {
        $page = $this->pageRows()->create(new NewPage(pageType: 'article'));
        $binnedPage = $this->pageRows()->create(new NewPage(pageType: 'article'));
        $model = $this->pageRows()->create(new NewPage(pageType: 'article', model: 1));
        $kind = $this->pageRows()->create(new NewPage(visible: 0, model: 2, contentKind: 'guide'));
        $laterPage = $this->pageRows()->create(new NewPage(pageType: 'article'));
        $this->pageRows()->moveToBin([$binnedPage], null);
        $mine = [$laterPage, $kind, $model, $binnedPage, $page];
        $none = $this->pageRows()->create(new NewPage(pageType: 'article'));
        $ofMine = static fn (array $ids): array => array_values(array_intersect($ids, $mine));

        // The pages the commands take: no model, out of the bin, by id.
        self::assertSame([$page, $laterPage], $ofMine($this->pageRows()->idsOutOfTheBin(model: 0)));
        // Every page out of the bin, the models and the contents of a kind with them.
        self::assertSame([$page, $model, $kind, $laterPage], $ofMine($this->pageRows()->idsOutOfTheBin()));
        // What the regeneration of the addresses takes: everything but the hidden contents of a kind.
        self::assertSame([$page, $model, $laterPage], $ofMine($this->pageRows()->idsOutOfTheBin(exceptModel: 2)));
        // Those asked for: the bin is out whatever the ids say, and the filter of the model still applies.
        self::assertSame([$page, $kind], $this->pageRows()->idsOutOfTheBin([$kind, $binnedPage, $page]));
        self::assertSame([$page], $this->pageRows()->idsOutOfTheBin([$kind, $binnedPage, $page], model: 0));
        self::assertSame([$page], $this->pageRows()->idsOutOfTheBin([$kind, $binnedPage, $page], exceptModel: 2));
        self::assertSame([], $this->pageRows()->idsOutOfTheBin([$none + 1000]));
    }

    /**
     * @return list<int|string|null>
     */
    private function columnsOf(StoredPageTexts $texts): array
    {
        return [
            $texts->title, $texts->slug, $texts->fixedUrl, $texts->chapo, $texts->description, $texts->metaTitle, $texts->metaDescription, $texts->ogTitle,
            $texts->ogDescription, $texts->ogImageId, $texts->twitterCard, $texts->canonical, $texts->noindex, $texts->nofollow, $texts->translatedFields,
        ];
    }

    public function testTheHiddenPagesOfAKindAreTheOnesOfThatKindOutOfTheBinByIdOrInTheBinTheLatestFirst(): void
    {
        $first = $this->pageRows()->create(new NewPage(visible: 0, model: 2, contentKind: 'guide'));
        $second = $this->pageRows()->create(new NewPage(visible: 0, model: 2, contentKind: 'guide'));
        $third = $this->pageRows()->create(new NewPage(visible: 0, model: 2, contentKind: 'guide'));
        $other = $this->pageRows()->create(new NewPage(visible: 0, model: 2, contentKind: 'other'));
        $ordinary = $this->pageRows()->create(new NewPage(contentKind: 'guide'));
        $model = $this->pageRows()->create(new NewPage(model: 1, contentKind: 'guide'));

        $ids = static fn (array $pages): array => array_map(static fn ($page): int => $page->id, $pages);

        self::assertSame([$first, $second, $third], $ids($this->pageRows()->ofKind('guide')));
        self::assertSame([$other], $ids($this->pageRows()->ofKind('other')), 'Another kind, the pages and the models of a type are left out.');
        self::assertSame([], $this->pageRows()->ofKind('ghost'));
        self::assertSame([], $this->pageRows()->ofKind('guide', inBin: true));

        self::mockTime(self::FIRST);
        $this->pageRows()->moveToBin([$second], null);
        self::mockTime(self::SECOND);
        $this->pageRows()->moveToBin([$first, $third], null);

        self::assertSame([$third, $first, $second], $ids($this->pageRows()->ofKind('guide', inBin: true)), 'The latest binned first, then the highest id first.');
        self::assertSame([], $this->pageRows()->ofKind('guide'));
        self::assertSame([$other], $ids($this->pageRows()->ofKind('other')));
    }

    public function testOverwritingAPageSetsEveryColumnOfTheValuesAndKeepsTheBinTheCreationAndTheTexts(): void
    {
        self::mockTime(self::FIRST);
        $tag = $this->aTag();
        $id = $this->pageRows()->create(new NewPage(parent: 4, position: 8, visible: 1, pageType: 'article', fields: '{"a":1}', imageId: 5, createdBy: 4));
        $this->pageRows()->writeTexts($id, new StoredPageTexts('fr_FR', title: 'Titre'), 4);
        self::mockTime('2026-06-01 12:00:00');
        $this->pageRows()->moveToBin([$id], 4);

        self::mockTime(self::SECOND);
        $this->pageRows()->overwrite($id, new NewPage(
            parent: 3,
            position: 2,
            visible: 0,
            pageType: 'recipe',
            model: 2,
            contentKind: 'guide',
            titleBand: 0,
            fields: '{"b":2}',
            imageId: 9,
            tagId: $tag,
            publishAt: new \DateTimeImmutable('2026-07-08 09:10:11'),
            unpublishAt: new \DateTimeImmutable('2026-08-09 10:11:12'),
            createdBy: 99,
        ), 6);

        $page = $this->pageRows()->find($id);

        self::assertNotNull($page);
        self::assertSame([3, 2, 0, 'recipe', 2, 'guide', 0, '{"b":2}', 9, $tag, 6], [
            $page->parent, $page->position, $page->visible, $page->pageType, $page->model, $page->contentKind, $page->titleBand,
            $page->fields, $page->imageId, $page->tagId, $page->updatedBy,
        ]);
        self::assertEquals(new \DateTimeImmutable('2026-07-08 09:10:11'), $page->publishAt);
        self::assertEquals(new \DateTimeImmutable('2026-08-09 10:11:12'), $page->unpublishAt);
        self::assertEquals(new \DateTimeImmutable(self::SECOND), $page->updatedAt, 'The clock of the core moves it.');
        self::assertSame(4, $page->createdBy, 'The values say who creates; an overwrite does not create.');
        self::assertEquals(new \DateTimeImmutable(self::FIRST), $page->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-06-01 12:00:00'), $page->deletedAt, 'The bin is not touched.');
        self::assertSame('Titre', $this->pageRows()->textsIn($id, 'fr_FR')->title, 'Nor the texts.');

        // Values that carry nothing clear what the page held.
        $this->pageRows()->overwrite($id, new NewPage(), null);

        $cleared = $this->pageRows()->find($id);

        self::assertNotNull($cleared);
        self::assertSame([0, 0, 1, 'default', 0, null, 1, null, null, null, null], [
            $cleared->parent, $cleared->position, $cleared->visible, $cleared->pageType, $cleared->model, $cleared->contentKind, $cleared->titleBand,
            $cleared->fields, $cleared->imageId, $cleared->tagId, $cleared->updatedBy,
        ]);
        self::assertNull($cleared->publishAt);
        self::assertNull($cleared->unpublishAt);
    }

    public function testOverwritingAPageLeavesTheOthersAloneAndOneThatDoesNotExistWritesNothing(): void
    {
        $first = $this->pageRows()->create(new NewPage(position: 1, createdBy: 2));
        $second = $this->pageRows()->create(new NewPage(position: 2, createdBy: 2));
        $before = $this->pageRows()->find($second);

        $this->pageRows()->overwrite($first, new NewPage(position: 9, model: 2, contentKind: 'guide'), 5);
        $this->pageRows()->overwrite($second + 1000, new NewPage(model: 2, contentKind: 'guide'), 1);

        self::assertEquals($before, $this->pageRows()->find($second), 'The next page is as it was.');
        self::assertNull($this->pageRows()->find($second + 1000));
        self::assertSame([$first], array_map(static fn ($page): int => $page->id, $this->pageRows()->ofKind('guide')));
    }
}

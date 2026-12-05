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

use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\StaleDraftException;
use OpenStudio\CmsBundle\Page\Storage\ImportedPageContent;
use OpenStudio\CmsBundle\Page\Storage\NewPageContent;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;

/**
 * The writes of the content of a page (lot J2b1). Dates come from the clock of the core: the case fixes it with
 * ClockSensitiveTrait of symfony/clock, which the test class uses.
 */
trait PageContentWritesContract
{
    abstract protected function contentRows(): PageContentRows;

    /** @param array<string, int|string|null> $columns */
    abstract protected function storePage(array $columns = []): int;

    /** @param array<string, int|string|null> $columns */
    abstract protected function storeContent(int $pageId, string $locale, array $columns): void;

    /** The column of the row as the table holds it (dates as `Y-m-d H:i:s`); null when there is no row or the column is null. */
    abstract protected function storedColumn(int $pageId, string $locale, string $column): ?string;

    /** How many rows the table holds for the page, in every language. */
    abstract protected function storedRowCount(int $pageId): int;

    public function testTheFirstDraftCreatesTheRowAndReadsBackAsWritten(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();

        self::assertNull($this->contentRows()->find($page, 'fr_FR'));

        $this->contentRows()->saveDraft($page, 'fr_FR', '{"sections":[]}', '<p>a</p>', 7, '{"by":"x"}', 1);

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertNotNull($row);
        self::assertSame($page, $row->pageId);
        self::assertSame('fr_FR', $row->locale);
        self::assertSame('{"sections":[]}', $row->draftDocument);
        self::assertSame('<p>a</p>', $row->draftHtml);
        self::assertSame('{"by":"x"}', $row->draftProvenance);
        self::assertSame(7, $row->draftUpdatedBy);
        self::assertSame(1, $row->draftVersion);
        self::assertNull($row->publishedDocument);
        self::assertNull($row->publishedHtml);
        self::assertNull($row->publishedAt);
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'created_at'));
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'updated_at'));
        self::assertNull($this->storedColumn($page, 'fr_FR', 'published_at'));
    }

    public function testADraftWithNoAuthorNorMarkReadsNulls(): void
    {
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', '{}', '', null, null, 1);

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertNull($row?->draftUpdatedBy);
        self::assertNull($row->draftProvenance);
        self::assertSame('', $row->draftHtml);
    }

    public function testAnotherDraftWritesTheSameRowAndMovesTheUpdateDateOnly(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', 'one', '<p>1</p>', 7, '{"m":1}', 1);
        $first = $this->contentRows()->find($page, 'fr_FR');
        self::mockTime('2026-06-01 10:05:00');

        $this->contentRows()->saveDraft($page, 'fr_FR', 'two', '<p>2</p>', 8, null, 2);

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertSame($first?->id, $row?->id);
        self::assertSame(1, $this->storedRowCount($page));
        self::assertSame('two', $row->draftDocument);
        self::assertSame('<p>2</p>', $row->draftHtml);
        self::assertSame(8, $row->draftUpdatedBy);
        self::assertSame(2, $row->draftVersion);
        self::assertSame('{"m":1}', $row->draftProvenance, 'A draft written with no mark leaves the mark it has.');
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'created_at'));
        self::assertSame('2026-06-01 10:05:00', $this->storedColumn($page, 'fr_FR', 'updated_at'));

        $this->contentRows()->saveDraft($page, 'fr_FR', 'three', '<p>3</p>', 8, '{"m":2}', 3);

        self::assertSame('{"m":2}', $this->contentRows()->find($page, 'fr_FR')?->draftProvenance);
    }

    public function testADraftIsKeptPerPageAndLanguage(): void
    {
        $first = $this->storePage();
        $second = $this->storePage();
        $this->contentRows()->saveDraft($first, 'fr_FR', 'a', '<p>a</p>', null, null, 1);
        $this->contentRows()->saveDraft($first, 'en_US', 'b', '<p>b</p>', null, null, 1);
        $this->contentRows()->saveDraft($second, 'fr_FR', 'c', '<p>c</p>', null, null, 1);
        $this->contentRows()->saveDraft($first, 'fr_FR', 'a2', '<p>a2</p>', null, null, 2);

        self::assertSame('a2', $this->contentRows()->find($first, 'fr_FR')?->draftDocument);
        self::assertSame('b', $this->contentRows()->find($first, 'en_US')?->draftDocument);
        self::assertSame('c', $this->contentRows()->find($second, 'fr_FR')?->draftDocument);
        self::assertSame(2, $this->storedRowCount($first));
    }

    public function testTheStringsAreStoredAsGivenNeverDecoded(): void
    {
        $page = $this->storePage();
        $document = '{"a": "é \/ ü" ,  "b":[1, 2.50]}';
        $this->contentRows()->saveDraft($page, 'fr_FR', $document, "<p>é</p>\n  <p>ü</p>", null, 'not json at all', 1);
        $this->contentRows()->publish($page, 'fr_FR', new ContentSnapshot($document, "<p>é</p>\n  <p>ü</p>", 'not json at all'));

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertSame($document, $row?->draftDocument);
        self::assertSame("<p>é</p>\n  <p>ü</p>", $row->draftHtml);
        self::assertSame('not json at all', $row->draftProvenance);
        self::assertSame($document, $row->publishedDocument);
        self::assertSame("<p>é</p>\n  <p>ü</p>", $row->publishedHtml);
        self::assertSame('not json at all', $row->publishedProvenance);
    }

    public function testFourByteCharactersComeBackAsTheyWentIn(): void
    {
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', "{\"d\":\"\u{1F600}\"}", "<p>D\u{1F600}</p>", null, "{\"x\":\"\u{1F600}\"}", 1);
        $this->contentRows()->publish($page, 'fr_FR', new ContentSnapshot("{\"p\":\"\u{1F600}\"}", "<p>P\u{1F600}</p>", "{\"y\":\"\u{1F600}\"}"));
        $this->contentRows()->followSource($page, 'fr_FR', 'en_US', "f\u{1F600}");

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertSame("{\"d\":\"\u{1F600}\"}", $row?->draftDocument);
        self::assertSame("<p>D\u{1F600}</p>", $row->draftHtml);
        self::assertSame("{\"x\":\"\u{1F600}\"}", $row->draftProvenance);
        self::assertSame("{\"p\":\"\u{1F600}\"}", $row->publishedDocument);
        self::assertSame("<p>P\u{1F600}</p>", $row->publishedHtml);
        self::assertSame("{\"y\":\"\u{1F600}\"}", $row->publishedProvenance);
        self::assertSame("f\u{1F600}", $row->sourceFingerprint);

        $this->contentRows()->rewritePublishedHtml($page, 'fr_FR', "<p>R\u{1F600}</p>");
        $this->contentRows()->rewriteDraftHtml($page, 'fr_FR', "<p>S\u{1F600}</p>");

        self::assertSame("<p>R\u{1F600}</p>", $this->contentRows()->find($page, 'fr_FR')?->publishedHtml);
        self::assertSame("<p>S\u{1F600}</p>", $this->contentRows()->find($page, 'fr_FR')->draftHtml);
    }

    public function testEnsureCreatesTheEmptyRowOnceAndLeavesARowAsItIs(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();

        $this->contentRows()->ensure($page, 'fr_FR');
        $created = $this->contentRows()->find($page, 'fr_FR');

        self::assertNotNull($created);
        self::assertNull($created->draftDocument);
        self::assertSame(0, $created->draftVersion);
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'created_at'));
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'updated_at'));

        self::mockTime('2026-06-01 10:30:00');
        $this->contentRows()->saveDraft($page, 'fr_FR', 'd', '<p>d</p>', 3, null, 1);
        self::mockTime('2026-06-01 11:00:00');
        $this->contentRows()->ensure($page, 'fr_FR');

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertSame($created->id, $row?->id);
        self::assertSame('d', $row->draftDocument);
        self::assertSame('2026-06-01 10:30:00', $this->storedColumn($page, 'fr_FR', 'updated_at'));
        self::assertSame(1, $this->storedRowCount($page));
    }

    public function testACreatedRowReadsBackWithItsDraftAndWhatItFollows(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();

        $this->contentRows()->create(new NewPageContent($page, 'fr_FR', '{"a":1}', '<p>a</p>', '{"m":1}', 9, 'en_US', 'fp'));

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertNotNull($row);
        self::assertSame('{"a":1}', $row->draftDocument);
        self::assertSame('<p>a</p>', $row->draftHtml);
        self::assertSame('{"m":1}', $row->draftProvenance);
        self::assertSame(9, $row->draftUpdatedBy);
        self::assertSame(0, $row->draftVersion);
        self::assertSame('en_US', $row->translatedFrom);
        self::assertSame('fp', $row->sourceFingerprint);
        self::assertNull($row->publishedDocument);
        self::assertNull($row->publishedAt);
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'created_at'));
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'updated_at'));

        $this->contentRows()->create(new NewPageContent($page, 'en_US'));

        $empty = $this->contentRows()->find($page, 'en_US');

        self::assertNotNull($empty);
        self::assertNull($empty->draftDocument);
        self::assertNull($empty->draftHtml);
        self::assertNull($empty->draftProvenance);
        self::assertNull($empty->draftUpdatedBy);
        self::assertNull($empty->translatedFrom);
        self::assertNull($empty->sourceFingerprint);
        self::assertSame(0, $empty->draftVersion);
    }

    public function testARowThatExistsIsNotCreatedAgainAndAPageThatDoesNotExistHoldsNone(): void
    {
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', 'kept', '<p>k</p>', null, null, 1);

        try {
            $this->contentRows()->create(new NewPageContent($page, 'fr_FR', 'other'));
            self::fail('A second row for the page and the language is refused.');
        } catch (\Throwable) {
            // Refused by the unique index.
        }

        self::assertSame('kept', $this->contentRows()->find($page, 'fr_FR')?->draftDocument);
        self::assertSame(1, $this->storedRowCount($page));

        $missing = $page + 1000;

        foreach ([
            fn () => $this->contentRows()->create(new NewPageContent($missing, 'fr_FR', 'x')),
            fn () => $this->contentRows()->saveDraft($missing, 'fr_FR', 'x', 'x', null, null, 1),
            fn () => $this->contentRows()->ensure($missing, 'fr_FR'),
            fn () => $this->contentRows()->publish($missing, 'fr_FR', new ContentSnapshot('x', 'x', null)),
        ] as $write) {
            try {
                $write();
                self::fail('A row for a page that does not exist is refused.');
            } catch (\Throwable) {
                // Refused by the key.
            }
        }

        self::assertNull($this->contentRows()->find($missing, 'fr_FR'));
        self::assertSame(0, $this->storedRowCount($missing));
    }

    public function testTheClaimReadsTheVersionOfTheDraftAndRefusesAStaleOne(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();

        self::assertSame(0, $this->contentRows()->claimDraft($page, 'fr_FR', null));
        self::assertSame(0, $this->contentRows()->claimDraft($page, 'fr_FR', 0));

        $this->contentRows()->saveDraft($page, 'fr_FR', 'd', '<p>d</p>', 4, null, 3);

        self::assertSame(3, $this->contentRows()->claimDraft($page, 'fr_FR', null));
        self::assertSame(3, $this->contentRows()->claimDraft($page, 'fr_FR', 3));

        try {
            $this->contentRows()->claimDraft($page, 'fr_FR', 2);
            self::fail('A version that is not the one of the draft is stale.');
        } catch (StaleDraftException $stale) {
            self::assertSame(2, $stale->readVersion);
            self::assertSame(3, $stale->currentVersion);
            self::assertSame(4, $stale->updatedBy);
            self::assertSame('2026-06-01 10:00:00', $stale->updatedAt?->format('Y-m-d H:i:s'));
        }

        try {
            $this->contentRows()->claimDraft($page, 'en_US', 1);
            self::fail('A row never saved is at version 0.');
        } catch (StaleDraftException $stale) {
            self::assertSame(1, $stale->readVersion);
            self::assertSame(0, $stale->currentVersion);
            self::assertNull($stale->updatedBy);
            self::assertNull($stale->updatedAt);
        }
    }

    public function testTheHtmlOfTheDraftIsRewrittenAlone(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', 'doc', '<p>old</p>', 5, '{"m":1}', 4);
        self::mockTime('2026-06-01 10:10:00');

        $this->contentRows()->rewriteDraftHtml($page, 'fr_FR', '<p>new</p>');

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertSame('<p>new</p>', $row?->draftHtml);
        self::assertSame('doc', $row->draftDocument);
        self::assertSame(4, $row->draftVersion);
        self::assertSame(5, $row->draftUpdatedBy);
        self::assertSame('{"m":1}', $row->draftProvenance);
        self::assertSame('2026-06-01 10:10:00', $this->storedColumn($page, 'fr_FR', 'updated_at'));

        $this->contentRows()->rewriteDraftHtml($page, 'en_US', '<p>x</p>');

        self::assertNull($this->contentRows()->find($page, 'en_US'));
    }

    public function testTheMarkOfTheDraftIsReplacedAndTheDateMovesOnlyWhenItChanges(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', 'doc', '<p>a</p>', null, '{"m":1}', 1);
        self::mockTime('2026-06-01 10:10:00');

        $this->contentRows()->replaceDraftProvenance($page, 'fr_FR', '{"m":1}');

        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'updated_at'));

        $this->contentRows()->replaceDraftProvenance($page, 'fr_FR', '{"m":2}');

        self::assertSame('{"m":2}', $this->contentRows()->find($page, 'fr_FR')?->draftProvenance);
        self::assertSame('2026-06-01 10:10:00', $this->storedColumn($page, 'fr_FR', 'updated_at'));
        self::mockTime('2026-06-01 10:20:00');

        $this->contentRows()->replaceDraftProvenance($page, 'fr_FR', null);

        self::assertNull($this->contentRows()->find($page, 'fr_FR')?->draftProvenance);
        self::assertSame('2026-06-01 10:20:00', $this->storedColumn($page, 'fr_FR', 'updated_at'));

        $this->contentRows()->replaceDraftProvenance($page, 'en_US', '{"m":3}');

        self::assertNull($this->contentRows()->find($page, 'en_US'));
    }

    public function testRemovingTheMarkTakesItOffTheDraftAndOffWhatIsOnline(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', 'doc', '<p>a</p>', 6, '{"d":1}', 2);
        $this->contentRows()->publish($page, 'fr_FR', new ContentSnapshot('doc', '<p>a</p>', '{"p":1}'));
        self::mockTime('2026-06-01 10:10:00');

        $this->contentRows()->removeProvenance($page, 'fr_FR');

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertNull($row?->draftProvenance);
        self::assertNull($row->publishedProvenance);
        self::assertSame('doc', $row->draftDocument);
        self::assertSame('doc', $row->publishedDocument);
        self::assertSame(2, $row->draftVersion);
        self::assertSame(6, $row->draftUpdatedBy);
        self::assertNotNull($row->publishedAt);
        self::assertSame('2026-06-01 10:10:00', $this->storedColumn($page, 'fr_FR', 'updated_at'));
        self::mockTime('2026-06-01 10:20:00');

        $this->contentRows()->removeProvenance($page, 'fr_FR');

        self::assertSame('2026-06-01 10:10:00', $this->storedColumn($page, 'fr_FR', 'updated_at'), 'Nothing to take off, nothing written.');
    }

    public function testTheMarkOfTheDraftAloneIsEnoughToTakeOffTheMarks(): void
    {
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', 'doc', '<p>a</p>', null, '{"d":1}', 1);
        $this->contentRows()->saveDraft($page, 'en_US', 'doc', '<p>a</p>', null, null, 1);
        $this->contentRows()->publish($page, 'en_US', new ContentSnapshot('doc', '<p>a</p>', '{"p":1}'));

        $this->contentRows()->removeProvenance($page, 'fr_FR');
        $this->contentRows()->removeProvenance($page, 'en_US');

        self::assertNull($this->contentRows()->find($page, 'fr_FR')?->draftProvenance);
        self::assertNull($this->contentRows()->find($page, 'en_US')?->publishedProvenance);
    }

    public function testPublishingPutsTheSnapshotOnlineAndDatesBothColumnsFromOneInstant(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', 'draft', '<p>draft</p>', 3, '{"d":1}', 1);
        self::mockTime('2026-06-01 10:30:00');

        $this->contentRows()->publish($page, 'fr_FR', new ContentSnapshot('shown', '<p>shown</p>', '{"p":1}'));

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertSame('shown', $row?->publishedDocument);
        self::assertSame('<p>shown</p>', $row->publishedHtml);
        self::assertSame('{"p":1}', $row->publishedProvenance);
        self::assertSame('draft', $row->draftDocument);
        self::assertSame('<p>draft</p>', $row->draftHtml);
        self::assertSame('{"d":1}', $row->draftProvenance);
        self::assertSame(1, $row->draftVersion);
        self::assertTrue($row->isPublished());
        self::assertSame('2026-06-01 10:30:00', $this->storedColumn($page, 'fr_FR', 'published_at'));
        self::assertSame('2026-06-01 10:30:00', $this->storedColumn($page, 'fr_FR', 'updated_at'), 'A page just published is not modified since its publication.');
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'created_at'));

        self::mockTime('2026-06-01 10:45:00');
        $this->contentRows()->saveDraft($page, 'fr_FR', 'edited', '<p>edited</p>', 3, null, 2);

        self::assertSame('2026-06-01 10:30:00', $this->storedColumn($page, 'fr_FR', 'published_at'));
        self::assertSame('2026-06-01 10:45:00', $this->storedColumn($page, 'fr_FR', 'updated_at'), 'An edit after the publication dates it later.');
    }

    public function testPublishingCreatesTheRowWhenThePageHoldsNone(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();

        $this->contentRows()->publish($page, 'fr_FR', new ContentSnapshot('doc', '<p>a</p>', null));

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertSame('<p>a</p>', $row?->publishedHtml);
        self::assertNull($row->draftDocument);
        self::assertSame(0, $row->draftVersion);
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'created_at'));
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'published_at'));
        self::assertSame(['fr_FR'], $this->contentRows()->publishedLocales($page));
        self::assertTrue($this->contentRows()->isPublished($page, 'fr_FR'));
    }

    public function testRenderingThePublishedHtmlAgainAndFollowingASourceKeepTheUpdateDate(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', 'doc', '<p>a</p>', null, null, 1);
        $this->contentRows()->publish($page, 'fr_FR', new ContentSnapshot('doc', '<p>a</p>', null));
        self::mockTime('2026-06-01 12:00:00');

        $this->contentRows()->rewritePublishedHtml($page, 'fr_FR', '<p>again</p>');

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertSame('<p>again</p>', $row?->publishedHtml);
        self::assertSame('<p>a</p>', $row->draftHtml);
        self::assertSame('doc', $row->publishedDocument);
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'updated_at'));
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'published_at'));

        $this->contentRows()->followSource($page, 'fr_FR', 'en_US', 'fingerprint');

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertSame('en_US', $row?->translatedFrom);
        self::assertSame('fingerprint', $row->sourceFingerprint);
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'updated_at'));

        $this->contentRows()->rewritePublishedHtml($page, 'de_DE', '<p>x</p>');
        $this->contentRows()->followSource($page, 'de_DE', 'en_US', 'x');

        self::assertNull($this->contentRows()->find($page, 'de_DE'));
    }

    public function testTakingAContentOfflineKeepsTheDraftAndMovesTheDateOnlyWhenSomethingWasOnline(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', 'doc', '<p>a</p>', 2, '{"d":1}', 1);
        $this->contentRows()->publish($page, 'fr_FR', new ContentSnapshot('doc', '<p>a</p>', '{"p":1}'));
        self::mockTime('2026-06-01 11:00:00');

        $this->contentRows()->takeOffline($page, 'fr_FR');

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertNull($row?->publishedDocument);
        self::assertNull($row->publishedHtml);
        self::assertNull($row->publishedProvenance);
        self::assertNull($row->publishedAt);
        self::assertFalse($row->isPublished());
        self::assertSame('doc', $row->draftDocument);
        self::assertSame('<p>a</p>', $row->draftHtml);
        self::assertSame('{"d":1}', $row->draftProvenance);
        self::assertSame([], $this->contentRows()->publishedLocales($page));
        self::assertSame('2026-06-01 11:00:00', $this->storedColumn($page, 'fr_FR', 'updated_at'));
        self::mockTime('2026-06-01 12:00:00');

        $this->contentRows()->takeOffline($page, 'fr_FR');
        $this->contentRows()->takeOffline($page, 'en_US');

        self::assertSame('2026-06-01 11:00:00', $this->storedColumn($page, 'fr_FR', 'updated_at'), 'Nothing was online: nothing is written.');
        self::assertNull($this->contentRows()->find($page, 'en_US'));
    }

    public function testTakingOfflineClearsWhatWasLeftOfAPublicationWhateverTheColumn(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['published_html' => '<p>html only</p>']);
        $this->storeContent($page, 'en_US', ['published_document' => '{"only":1}']);
        $this->storeContent($page, 'de_DE', ['published_provenance' => '{"only":1}']);
        self::mockTime('2026-06-01 11:00:00');

        foreach (['fr_FR', 'en_US', 'de_DE'] as $locale) {
            $this->contentRows()->takeOffline($page, $locale);

            $row = $this->contentRows()->find($page, $locale);

            self::assertNull($row?->publishedHtml, $locale);
            self::assertNull($row->publishedDocument, $locale);
            self::assertNull($row->publishedProvenance, $locale);
            self::assertSame('2026-06-01 11:00:00', $this->storedColumn($page, $locale, 'updated_at'), $locale);
        }
    }

    public function testEveryGestureTouchesTheLanguageGivenAndNoOtherOfThePage(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();

        foreach (['fr_FR', 'en_US'] as $locale) {
            $this->contentRows()->saveDraft($page, $locale, 'doc-'.$locale, '<p>'.$locale.'</p>', 3, '{"d":"'.$locale.'"}', 1);
            $this->contentRows()->publish($page, $locale, new ContentSnapshot('doc-'.$locale, '<p>'.$locale.'</p>', '{"p":"'.$locale.'"}'));
        }

        $before = $this->contentRows()->find($page, 'en_US');
        self::mockTime('2026-06-01 11:00:00');

        $this->contentRows()->rewriteDraftHtml($page, 'fr_FR', '<p>changed</p>');
        $this->contentRows()->rewritePublishedHtml($page, 'fr_FR', '<p>changed</p>');
        $this->contentRows()->followSource($page, 'fr_FR', 'de_DE', 'fp');
        $this->contentRows()->replaceDraftProvenance($page, 'fr_FR', '{"d":"new"}');
        $this->contentRows()->removeProvenance($page, 'fr_FR');
        $this->contentRows()->takeOffline($page, 'fr_FR');
        $this->contentRows()->saveDraft($page, 'fr_FR', 'edited', '<p>edited</p>', 4, null, 2);
        $this->contentRows()->publish($page, 'fr_FR', new ContentSnapshot('edited', '<p>edited</p>', null));

        self::assertEquals($before, $this->contentRows()->find($page, 'en_US'));
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'en_US', 'updated_at'));
    }

    public function testTheLanguagesOfAPageComeInTheOrderOfItsRows(): void
    {
        $page = $this->storePage();
        $other = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', 'doc', '<p>a</p>', null, null, 1);
        $this->contentRows()->ensure($page, 'en_US');
        $this->contentRows()->saveDraft($page, 'de_DE', 'doc', '<p>a</p>', null, null, 1);
        $this->contentRows()->publish($page, 'de_DE', new ContentSnapshot('doc', '<p>a</p>', null));
        $this->contentRows()->publish($page, 'en_US', new ContentSnapshot('doc', '<p>a</p>', null));
        $this->contentRows()->saveDraft($other, 'es_ES', 'doc', '<p>a</p>', null, null, 1);

        self::assertSame(['fr_FR', 'en_US', 'de_DE'], $this->contentRows()->locales($page));
        self::assertSame(['fr_FR', 'de_DE'], $this->contentRows()->localesWithDraft($page, []));
        self::assertSame(['de_DE'], $this->contentRows()->localesWithDraft($page, ['de_DE', 'es_ES']));
        self::assertSame([], $this->contentRows()->localesWithDraft($page, ['en_US']));
        self::assertSame(['en_US', 'de_DE'], $this->contentRows()->localesWithPublishedDocument($page, []));
        self::assertSame(['en_US'], $this->contentRows()->localesWithPublishedDocument($page, ['en_US', 'fr_FR']));
        self::assertSame([], $this->contentRows()->localesWithPublishedDocument($other, []));
        self::assertSame(['es_ES'], $this->contentRows()->locales($other));
        self::assertSame([], $this->contentRows()->locales($page + 1000));
    }

    public function testAnImportCreatesTheRowAtVersionZeroWithTheDatesItCarries(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();

        $this->contentRows()->overwrite($page, 'fr_FR', new ImportedPageContent('{"d":1}', '<p>d</p>', '{"by":"d"}', '{"p":1}', '<p>p</p>', '{"by":"p"}', new \DateTimeImmutable('2026-03-04 10:20:30'), new \DateTimeImmutable('2026-03-05 11:21:31')));

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertNotNull($row);
        self::assertSame(['{"d":1}', '<p>d</p>', '{"by":"d"}', '{"p":1}', '<p>p</p>', '{"by":"p"}', 0, null], [
            $row->draftDocument, $row->draftHtml, $row->draftProvenance, $row->publishedDocument, $row->publishedHtml, $row->publishedProvenance, $row->draftVersion, $row->draftUpdatedBy,
        ]);
        self::assertSame('2026-03-04 10:20:30', $this->storedColumn($page, 'fr_FR', 'published_at'));
        self::assertSame('2026-03-05 11:21:31', $this->storedColumn($page, 'fr_FR', 'updated_at'), 'The date the file carries.');
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'created_at'), 'The row is created now.');
        self::assertSame(1, $this->storedRowCount($page));
    }

    public function testAnImportOverARowMovesItsVersionByOneAndKeepsWhatItDoesNotCarry(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->storePage();
        $this->contentRows()->create(new NewPageContent($page, 'fr_FR', 'old', '<p>old</p>', null, 8, 'en_US', 'fingerprint'));
        $this->contentRows()->publish($page, 'fr_FR', new ContentSnapshot('pub', '<p>pub</p>', '{"by":"x"}'));

        self::mockTime('2026-06-02 10:00:00');
        $this->contentRows()->overwrite($page, 'fr_FR', new ImportedPageContent('new', '<p>new</p>', null, null, null, null, null, new \DateTimeImmutable('2026-01-02 03:04:05')));

        $row = $this->contentRows()->find($page, 'fr_FR');

        self::assertNotNull($row);
        self::assertSame(['new', '<p>new</p>', null, null, null, null, null, 1], [
            $row->draftDocument, $row->draftHtml, $row->draftProvenance, $row->publishedDocument, $row->publishedHtml, $row->publishedProvenance, $row->publishedAt, $row->draftVersion,
        ], 'What the file does not carry online goes: it carries nothing.');
        self::assertSame([8, 'en_US', 'fingerprint'], [$row->draftUpdatedBy, $row->translatedFrom, $row->sourceFingerprint], 'The author of the draft and the language followed stay.');
        self::assertSame('2026-01-02 03:04:05', $this->storedColumn($page, 'fr_FR', 'updated_at'));
        self::assertSame('2026-06-01 10:00:00', $this->storedColumn($page, 'fr_FR', 'created_at'), 'The row is not created again.');

        $this->contentRows()->overwrite($page, 'fr_FR', new ImportedPageContent('again', '<p>again</p>', null, null, null, null, null, new \DateTimeImmutable('2026-01-02 03:04:05')));

        self::assertSame(2, $this->contentRows()->find($page, 'fr_FR')?->draftVersion);
        self::assertSame(1, $this->storedRowCount($page));
    }

    public function testAnImportWritesItsLanguageOnlyAndRefusesAPageThatDoesNotExist(): void
    {
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'en_US', 'english', '<p>e</p>', null, null, 1);

        $this->contentRows()->overwrite($page, 'fr_FR', new ImportedPageContent('fr', '<p>f</p>', null, null, null, null, null, new \DateTimeImmutable('2026-01-02 03:04:05')));

        $english = $this->contentRows()->find($page, 'en_US');
        self::assertSame(['english', 1], [$english?->draftDocument, $english?->draftVersion]);

        $missing = $page + 1000;

        try {
            $this->contentRows()->overwrite($missing, 'fr_FR', new ImportedPageContent('x', 'x', null, null, null, null, null, new \DateTimeImmutable('2026-01-02 03:04:05')));
            self::fail('A row for a page that does not exist is refused.');
        } catch (\Throwable) {
            // Refused by the key.
        }

        self::assertSame(0, $this->storedRowCount($missing));
    }
}

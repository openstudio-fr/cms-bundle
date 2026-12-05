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

namespace OpenStudio\CmsBundle\Tests\Contract\Catalogue;

use OpenStudio\CmsBundle\Catalogue\Storage\ImportedItemContent;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\StaleDraftException;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\Clock;

/**
 * The contract of the storage of the documents of the catalogue items, written once and run with each adapter: a
 * row belongs to an item (its family and its id) and a language and is only reached through them, one row per key
 * (the first draft creates it), the strings are stored as given, the dates come from the clock of the core to the
 * second, and a gesture that is not an edit leaves the date of the last update alone. Only the Thelia adapter
 * implements the port. The test case uses ClockSensitiveTrait of symfony/clock.
 *
 * The ids used are far above those of the shop, and the lists are cut to them.
 */
trait ItemContentRowsContract
{
    private const int BASE = 900000;

    abstract protected function contentRows(): ItemContentRows;

    /**
     * `created_at`, `updated_at` and `published_at` of the row of the key, as the table holds them; null when it
     * holds no row.
     *
     * @return array{created: string, updated: string, published: string|null}|null
     */
    abstract protected function storedDates(ContentKey $key): ?array;

    /** How many rows the table holds for the family and the id, in every language. */
    abstract protected function storedRowCount(string $itemType, int $itemId): int;

    public function testTheFirstDraftCreatesTheRowAndReadsBackAsWritten(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $key = $this->key();

        self::assertNull($this->contentRows()->find($key));

        $this->contentRows()->saveDraft($key, '{"sections":[]}', '<p>a</p>', 7, '{"by":"x"}', 1);

        $row = $this->contentRows()->find($key);

        self::assertNotNull($row);
        self::assertGreaterThan(0, $row->id);
        self::assertSame('product', $row->itemType);
        self::assertSame(self::BASE + 1, $row->itemId);
        self::assertSame('fr_FR', $row->locale);
        self::assertSame('{"sections":[]}', $row->draftDocument);
        self::assertSame('<p>a</p>', $row->draftHtml);
        self::assertSame('{"by":"x"}', $row->draftProvenance);
        self::assertSame(7, $row->draftUpdatedBy);
        self::assertSame(1, $row->draftVersion);
        self::assertNull($row->publishedDocument);
        self::assertNull($row->publishedHtml);
        self::assertNull($row->publishedProvenance);
        self::assertNull($row->publishedAt);
        self::assertNull($row->translatedFrom);
        self::assertNull($row->sourceFingerprint);
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:00:00'), $row->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:00:00'), $row->updatedAt);
        self::assertSame(['created' => '2026-06-01 10:00:00', 'updated' => '2026-06-01 10:00:00', 'published' => null], $this->storedDates($key));
    }

    public function testADraftWithNoAuthorNorMarkReadsNulls(): void
    {
        $key = $this->key();
        $this->contentRows()->saveDraft($key, '{}', '', null, null, 1);

        $row = $this->contentRows()->find($key);

        self::assertNull($row?->draftUpdatedBy);
        self::assertNull($row->draftProvenance);
        self::assertSame('', $row->draftHtml);
    }

    public function testAnotherDraftWritesTheSameRowAndMovesTheUpdateDateOnly(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $key = $this->key();
        $this->contentRows()->saveDraft($key, 'one', '<p>1</p>', 7, '{"m":1}', 1);
        $first = $this->contentRows()->find($key);
        self::mockTime('2026-06-01 10:05:00');

        $this->contentRows()->saveDraft($key, 'two', '<p>2</p>', 8, null, 2);

        $row = $this->contentRows()->find($key);

        self::assertSame($first?->id, $row?->id);
        self::assertSame(1, $this->storedRowCount('product', self::BASE + 1));
        self::assertSame('two', $row->draftDocument);
        self::assertSame('<p>2</p>', $row->draftHtml);
        self::assertSame(8, $row->draftUpdatedBy);
        self::assertSame(2, $row->draftVersion);
        self::assertSame('{"m":1}', $row->draftProvenance, 'A draft written with no mark leaves the mark it has.');
        self::assertSame(['created' => '2026-06-01 10:00:00', 'updated' => '2026-06-01 10:05:00', 'published' => null], $this->storedDates($key));
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:00:00'), $row->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:05:00'), $row->updatedAt);

        $this->contentRows()->saveDraft($key, 'three', '<p>3</p>', 8, '{"m":2}', 3);

        self::assertSame('{"m":2}', $this->contentRows()->find($key)?->draftProvenance);
        self::assertSame(1, $this->storedRowCount('product', self::BASE + 1));
    }

    public function testTheStringsAreStoredAsGivenNeverDecoded(): void
    {
        $key = $this->key();
        $document = '{"a": "é \/ ü" ,  "b":[1, 2.50]}';
        $this->contentRows()->saveDraft($key, $document, "<p>é</p>\n  <p>ü</p>", null, 'not json at all', 1);
        $this->contentRows()->publish($key, new ContentSnapshot($document, "<p>é</p>\n  <p>ü</p>", 'not json at all'));

        $row = $this->contentRows()->find($key);

        self::assertSame($document, $row?->draftDocument);
        self::assertSame("<p>é</p>\n  <p>ü</p>", $row->draftHtml);
        self::assertSame('not json at all', $row->draftProvenance);
        self::assertSame($document, $row->publishedDocument);
        self::assertSame('not json at all', $row->publishedProvenance);
    }

    public function testFourByteCharactersComeBackAsTheyWentIn(): void
    {
        $key = $this->key();
        $this->contentRows()->saveDraft($key, "{\"t\":\"Hi \u{1F600}\"}", "<p>\u{1F600}</p>", null, "{\"m\":\"\u{1F4F7}\"}", 1);
        $this->contentRows()->publish($key, new ContentSnapshot("{\"t\":\"Hi \u{1F600}\"}", "<p>\u{1F600}</p>", "{\"m\":\"\u{1F4F7}\"}"));

        $row = $this->contentRows()->find($key);

        self::assertSame("{\"t\":\"Hi \u{1F600}\"}", $row?->draftDocument);
        self::assertSame("<p>\u{1F600}</p>", $row->draftHtml);
        self::assertSame("{\"m\":\"\u{1F4F7}\"}", $row->draftProvenance);
        self::assertSame("<p>\u{1F600}</p>", $row->publishedHtml);
        self::assertSame("{\"m\":\"\u{1F4F7}\"}", $row->publishedProvenance);
    }

    public function testARowIsOnlyReachedByItsOwnFamilyIdAndLanguage(): void
    {
        $this->contentRows()->saveDraft($this->key(1, 'product', 'fr_FR'), 'product-fr', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(1, 'product', 'en_US'), 'product-en', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(1, 'category', 'fr_FR'), 'category-fr', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(2, 'product', 'fr_FR'), 'product-2', 'h', null, null, 1);

        self::assertSame('product-fr', $this->contentRows()->find($this->key(1, 'product', 'fr_FR'))?->draftDocument);
        self::assertSame('product-en', $this->contentRows()->find($this->key(1, 'product', 'en_US'))?->draftDocument);
        self::assertSame('category-fr', $this->contentRows()->find($this->key(1, 'category', 'fr_FR'))?->draftDocument);
        self::assertSame('product-2', $this->contentRows()->find($this->key(2, 'product', 'fr_FR'))?->draftDocument);
        self::assertNull($this->contentRows()->find($this->key(1, 'product', 'de_DE')));
        self::assertNull($this->contentRows()->find($this->key(1, 'folder', 'fr_FR')));
        self::assertNull($this->contentRows()->find($this->key(3, 'product', 'fr_FR')));

        $this->contentRows()->saveDraft($this->key(1, 'product', 'fr_FR'), 'changed', 'h', null, null, 2);
        $this->contentRows()->publish($this->key(1, 'product', 'en_US'), new ContentSnapshot('online', 'h', null));
        $this->contentRows()->takeOffline($this->key(1, 'category', 'fr_FR'));
        $this->contentRows()->replaceDraftProvenance($this->key(2, 'product', 'fr_FR'), 'mark');

        self::assertSame('product-en', $this->contentRows()->find($this->key(1, 'product', 'en_US'))?->draftDocument);
        self::assertSame('category-fr', $this->contentRows()->find($this->key(1, 'category', 'fr_FR'))?->draftDocument);
        self::assertNull($this->contentRows()->find($this->key(1, 'product', 'fr_FR'))?->publishedDocument);
        self::assertNull($this->contentRows()->find($this->key(1, 'category', 'fr_FR'))?->draftProvenance);
        self::assertNull($this->contentRows()->find($this->key(1, 'product', 'en_US'))?->draftProvenance);
    }

    public function testPublishingPutsTheSnapshotOnlineWithOneInstantForBothDates(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $key = $this->key();
        $this->contentRows()->saveDraft($key, 'draft', '<p>draft</p>', 3, '{"d":1}', 1);
        self::mockTime('2026-06-01 11:00:00');

        $this->contentRows()->publish($key, new ContentSnapshot('online', '<p>online</p>', '{"p":1}'));

        $row = $this->contentRows()->find($key);

        self::assertSame('online', $row?->publishedDocument);
        self::assertSame('<p>online</p>', $row->publishedHtml);
        self::assertSame('{"p":1}', $row->publishedProvenance);
        self::assertSame('draft', $row->draftDocument, 'Publishing leaves the draft as it is.');
        self::assertSame('<p>draft</p>', $row->draftHtml);
        self::assertSame('{"d":1}', $row->draftProvenance);
        self::assertSame(3, $row->draftUpdatedBy);
        self::assertSame(1, $row->draftVersion);
        self::assertSame(['created' => '2026-06-01 10:00:00', 'updated' => '2026-06-01 11:00:00', 'published' => '2026-06-01 11:00:00'], $this->storedDates($key));
    }

    /** A clock that moves at every reading, as a second turning between the two dates of a publication would. */
    public function testPublishingReadsTheClockOnce(): void
    {
        $key = $this->key();
        $this->contentRows()->saveDraft($key, 'draft', '<p>draft</p>', null, null, 1);
        $previous = Clock::get();
        Clock::set(new class implements ClockInterface {
            private int $reads = 0;

            public function now(): \DateTimeImmutable
            {
                return (new \DateTimeImmutable('2026-06-01 12:00:00'))->modify('+'.$this->reads++.' seconds');
            }
        });

        try {
            $this->contentRows()->publish($key, new ContentSnapshot('online', '<p>online</p>', null));
        } finally {
            Clock::set($previous);
        }

        $dates = $this->storedDates($key);

        self::assertNotNull($dates);
        self::assertSame($dates['updated'], $dates['published']);
    }

    public function testAnEditAfterThePublicationReadsAsLaterAndTheSameSecondDoesNot(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $key = $this->key();
        $this->contentRows()->saveDraft($key, 'draft', '<p>draft</p>', null, null, 1);
        $this->contentRows()->publish($key, new ContentSnapshot('draft', '<p>draft</p>', null));
        $published = $this->contentRows()->find($key);

        self::assertNotNull($published?->publishedAt);
        self::assertEquals($published->publishedAt, $published->updatedAt);

        $this->contentRows()->saveDraft($key, 'draft', '<p>draft</p>', null, null, 2);

        self::assertEquals($published->publishedAt, $this->contentRows()->find($key)?->updatedAt);

        self::mockTime('2026-06-01 10:00:05');
        $this->contentRows()->saveDraft($key, 'draft 2', '<p>draft 2</p>', null, null, 3);
        $after = $this->contentRows()->find($key);

        self::assertGreaterThan($after?->publishedAt, $after->updatedAt);
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:00:00'), $after->publishedAt);
    }

    public function testPublishingAKeyThatHoldsNoRowCreatesIt(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $key = $this->key();

        $this->contentRows()->publish($key, new ContentSnapshot('online', '<p>online</p>', null));

        $row = $this->contentRows()->find($key);

        self::assertSame('online', $row?->publishedDocument);
        self::assertNull($row->draftDocument);
        self::assertSame(0, $row->draftVersion);
        self::assertSame(['created' => '2026-06-01 10:00:00', 'updated' => '2026-06-01 10:00:00', 'published' => '2026-06-01 10:00:00'], $this->storedDates($key));
    }

    public function testRewritingThePublishedHtmlLeavesTheDatesAndTheDraft(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $key = $this->key();
        $this->contentRows()->saveDraft($key, 'draft', '<p>draft</p>', 3, '{"d":1}', 1);
        $this->contentRows()->publish($key, new ContentSnapshot('online', '<p>online</p>', '{"p":1}'));
        self::mockTime('2026-06-02 10:00:00');

        $this->contentRows()->rewritePublishedHtml($key, '<p>again</p>');

        $row = $this->contentRows()->find($key);

        self::assertSame('<p>again</p>', $row?->publishedHtml);
        self::assertSame('online', $row->publishedDocument);
        self::assertSame('{"p":1}', $row->publishedProvenance);
        self::assertSame('draft', $row->draftDocument);
        self::assertSame('<p>draft</p>', $row->draftHtml);
        self::assertSame(['created' => '2026-06-01 10:00:00', 'updated' => '2026-06-01 10:00:00', 'published' => '2026-06-01 10:00:00'], $this->storedDates($key));
    }

    public function testRewritingTheHtmlOfAKeyThatHoldsNoRowCreatesNothing(): void
    {
        $this->contentRows()->rewritePublishedHtml($this->key(), '<p>x</p>');

        self::assertNull($this->contentRows()->find($this->key()));
        self::assertSame(0, $this->storedRowCount('product', self::BASE + 1));
    }

    public function testFollowingASourceIsNotAnEdit(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $key = $this->key();
        $this->contentRows()->saveDraft($key, 'draft', '<p>draft</p>', null, null, 1);
        self::mockTime('2026-06-02 10:00:00');

        $this->contentRows()->followSource($key, 'en_US', 'abc123');

        $row = $this->contentRows()->find($key);

        self::assertSame('en_US', $row?->translatedFrom);
        self::assertSame('abc123', $row->sourceFingerprint);
        self::assertSame('draft', $row->draftDocument);
        self::assertSame(1, $row->draftVersion);
        self::assertSame(['created' => '2026-06-01 10:00:00', 'updated' => '2026-06-01 10:00:00', 'published' => null], $this->storedDates($key));
        self::assertNull($this->contentRows()->find($this->key(2))?->translatedFrom);
    }

    public function testFollowingASourceOnAKeyThatHoldsNoRowCreatesNothing(): void
    {
        $this->contentRows()->followSource($this->key(), 'en_US', 'abc');

        self::assertNull($this->contentRows()->find($this->key()));
        self::assertSame(0, $this->storedRowCount('product', self::BASE + 1));
    }

    public function testTakingOfflineDropsWhatWasOnlineAndKeepsTheDraft(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $key = $this->key();
        $this->contentRows()->saveDraft($key, 'draft', '<p>draft</p>', 3, '{"d":1}', 1);
        $this->contentRows()->publish($key, new ContentSnapshot('online', '<p>online</p>', '{"p":1}'));
        self::mockTime('2026-06-02 10:00:00');

        $this->contentRows()->takeOffline($key);

        $row = $this->contentRows()->find($key);

        self::assertNull($row?->publishedDocument);
        self::assertNull($row->publishedHtml);
        self::assertNull($row->publishedProvenance);
        self::assertNull($row->publishedAt);
        self::assertSame('draft', $row->draftDocument);
        self::assertSame('<p>draft</p>', $row->draftHtml);
        self::assertSame('{"d":1}', $row->draftProvenance);
        self::assertSame(['created' => '2026-06-01 10:00:00', 'updated' => '2026-06-02 10:00:00', 'published' => null], $this->storedDates($key));
    }

    public function testTakingOfflineWhatIsNotOnlineChangesNothing(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $key = $this->key();
        $this->contentRows()->saveDraft($key, 'draft', '<p>draft</p>', null, null, 1);
        self::mockTime('2026-06-02 10:00:00');

        $this->contentRows()->takeOffline($key);
        $this->contentRows()->takeOffline($this->key(2));

        self::assertSame(['created' => '2026-06-01 10:00:00', 'updated' => '2026-06-01 10:00:00', 'published' => null], $this->storedDates($key));
        self::assertNull($this->contentRows()->find($this->key(2)));
        self::assertSame(0, $this->storedRowCount('product', self::BASE + 2));
    }

    public function testReplacingTheMarkOfTheDraft(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $key = $this->key();
        $this->contentRows()->saveDraft($key, 'draft', '<p>draft</p>', 3, '{"d":1}', 4);
        self::mockTime('2026-06-02 10:00:00');

        $this->contentRows()->replaceDraftProvenance($key, '{"d":2}');

        $row = $this->contentRows()->find($key);

        self::assertSame('{"d":2}', $row?->draftProvenance);
        self::assertSame('draft', $row->draftDocument);
        self::assertSame(4, $row->draftVersion);
        self::assertSame(3, $row->draftUpdatedBy);
        self::assertSame('2026-06-02 10:00:00', $this->storedDates($key)['updated'] ?? null);

        self::mockTime('2026-06-03 10:00:00');
        $this->contentRows()->replaceDraftProvenance($key, '{"d":2}');

        self::assertSame('2026-06-02 10:00:00', $this->storedDates($key)['updated'] ?? null, 'The same mark changes nothing.');

        $this->contentRows()->replaceDraftProvenance($key, null);

        self::assertNull($this->contentRows()->find($key)?->draftProvenance);
        self::assertSame('2026-06-03 10:00:00', $this->storedDates($key)['updated'] ?? null);
    }

    public function testReplacingTheMarkOfAKeyThatHoldsNoRowCreatesNothing(): void
    {
        $this->contentRows()->replaceDraftProvenance($this->key(), '{"d":1}');

        self::assertNull($this->contentRows()->find($this->key()));
        self::assertSame(0, $this->storedRowCount('product', self::BASE + 1));
    }

    public function testTheDraftsOfAnItemComeByLanguage(): void
    {
        $this->contentRows()->saveDraft($this->key(1, 'product', 'fr_FR'), 'fr', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(1, 'product', 'en_US'), 'en', 'h', null, null, 1);
        $this->contentRows()->publish($this->key(1, 'product', 'de_DE'), new ContentSnapshot('de', 'h', null));
        $this->contentRows()->saveDraft($this->key(1, 'category', 'it_IT'), 'category', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(2, 'product', 'es_ES'), 'other', 'h', null, null, 1);

        $drafts = $this->contentRows()->draftsByLocale('product', self::BASE + 1);
        ksort($drafts);

        self::assertSame(['de_DE' => null, 'en_US' => 'en', 'fr_FR' => 'fr'], $drafts);
        self::assertSame([], $this->contentRows()->draftsByLocale('product', self::BASE + 3));
    }

    public function testAnItemIsHeldWhateverTheLanguage(): void
    {
        $this->contentRows()->saveDraft($this->key(1, 'product', 'en_US'), 'en', 'h', null, null, 1);

        self::assertTrue($this->contentRows()->held('product', self::BASE + 1));
        self::assertFalse($this->contentRows()->held('category', self::BASE + 1));
        self::assertFalse($this->contentRows()->held('product', self::BASE + 2));
    }

    public function testTheDocumentsComeByFamilyThenIdThenLanguage(): void
    {
        $this->contentRows()->saveDraft($this->key(2, 'product', 'fr_FR'), 'p2-fr', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(1, 'product', 'fr_FR'), 'p1-fr', 'h', null, null, 1);
        $this->contentRows()->publish($this->key(1, 'product', 'fr_FR'), new ContentSnapshot('p1-fr-online', 'h', null));
        $this->contentRows()->saveDraft($this->key(1, 'product', 'en_US'), 'p1-en', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(3, 'category', 'fr_FR'), 'c3-fr', 'h', null, null, 1);
        $this->contentRows()->publish($this->key(4, 'folder', 'fr_FR'), new ContentSnapshot('f4-online', 'h', null));

        $documents = array_values(array_filter($this->contentRows()->documents(), static fn ($row): bool => $row->itemId >= self::BASE));

        self::assertSame(
            [
                ['category', self::BASE + 3, 'fr_FR', 'c3-fr', null],
                ['folder', self::BASE + 4, 'fr_FR', null, 'f4-online'],
                ['product', self::BASE + 1, 'en_US', 'p1-en', null],
                ['product', self::BASE + 1, 'fr_FR', 'p1-fr', 'p1-fr-online'],
                ['product', self::BASE + 2, 'fr_FR', 'p2-fr', null],
            ],
            array_map(static fn ($row): array => [$row->itemType, $row->itemId, $row->locale, $row->draftDocument, $row->publishedDocument], $documents),
        );
    }

    public function testEveryRowIsReadWithItsColumnsByFamilyThenIdThenLanguage(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $this->contentRows()->saveDraft($this->key(2, 'product', 'fr_FR'), 'p2-fr', '<p>p2</p>', 7, '{"by":"x"}', 1);
        $this->contentRows()->saveDraft($this->key(1, 'product', 'fr_FR'), 'p1-fr', '<p>p1</p>', null, null, 1);
        $this->contentRows()->publish($this->key(1, 'product', 'fr_FR'), new ContentSnapshot('p1-online', '<p>on</p>', '{"by":"y"}'));
        $this->contentRows()->saveDraft($this->key(1, 'product', 'en_US'), 'p1-en', '<p>en</p>', null, null, 1);
        $this->contentRows()->saveDraft($this->key(3, 'category', 'fr_FR'), 'c3-fr', '<p>c3</p>', null, null, 1);

        $rows = array_values(array_filter($this->contentRows()->all(), static fn ($row): bool => $row->itemId >= self::BASE));

        self::assertSame(
            [['category', self::BASE + 3, 'fr_FR'], ['product', self::BASE + 1, 'en_US'], ['product', self::BASE + 1, 'fr_FR'], ['product', self::BASE + 2, 'fr_FR']],
            array_map(static fn ($row): array => [$row->itemType, $row->itemId, $row->locale], $rows),
        );
        self::assertSame('p1-fr', $rows[2]->draftDocument);
        self::assertSame('<p>p1</p>', $rows[2]->draftHtml);
        self::assertSame('p1-online', $rows[2]->publishedDocument);
        self::assertSame('<p>on</p>', $rows[2]->publishedHtml);
        self::assertSame('{"by":"y"}', $rows[2]->publishedProvenance);
        self::assertNotNull($rows[2]->publishedAt);
        self::assertSame(7, $rows[3]->draftUpdatedBy);
        self::assertNull($rows[1]->publishedDocument);
        self::assertNull($rows[1]->publishedAt);
    }

    public function testTheRowsHoldingATextAreFoundByEitherDocument(): void
    {
        $this->contentRows()->saveDraft($this->key(3, 'product', 'fr_FR'), '{"component":"Needle"}', 'h', null, null, 1);
        $this->contentRows()->publish($this->key(2, 'product', 'fr_FR'), new ContentSnapshot('{"component":"Needle"}', 'h', null));
        $this->contentRows()->saveDraft($this->key(1, 'category', 'fr_FR'), '{"component":"Needle"}', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(1, 'category', 'en_US'), '{"component":"Needle"}', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(4, 'product', 'fr_FR'), '{"component":"Other"}', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(5, 'product', 'fr_FR'), 'no document of that name', '{"component":"Needle"}', null, null, 1);

        $found = array_map(
            static fn ($row): array => [$row->itemType, $row->itemId, $row->locale, $row->draftDocument, $row->publishedDocument],
            array_values(array_filter($this->contentRows()->documentsHolding('"Needle"'), static fn ($row): bool => $row->itemId >= self::BASE)),
        );

        self::assertSame(
            [
                ['category', self::BASE + 1, 'en_US', '{"component":"Needle"}', null],
                ['category', self::BASE + 1, 'fr_FR', '{"component":"Needle"}', null],
                ['product', self::BASE + 2, 'fr_FR', null, '{"component":"Needle"}'],
                ['product', self::BASE + 3, 'fr_FR', '{"component":"Needle"}', null],
            ],
            $found,
        );
        self::assertSame([], array_filter($this->contentRows()->documentsHolding('"Absent"'), static fn ($row): bool => $row->itemId >= self::BASE));
    }

    public function testTheWildcardsAndTheBackslashOfATextAreTheCharactersThemselves(): void
    {
        $this->contentRows()->saveDraft($this->key(1), '{"component":"100%"}', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(2), '{"component":"1000"}', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(3), '{"component":"a_b"}', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(4), '{"component":"axb"}', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(5), '{"component":"a\\\\b"}', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(6), '{"component":"a\\b"}', 'h', null, null, 1);

        $ids = static fn (array $rows): array => array_values(array_map(static fn ($row): int => $row->itemId - self::BASE, array_filter($rows, static fn ($row): bool => $row->itemId >= self::BASE)));

        self::assertSame([1], $ids($this->contentRows()->documentsHolding('"100%"')));
        self::assertSame([3], $ids($this->contentRows()->documentsHolding('"a_b"')));
        self::assertSame([5], $ids($this->contentRows()->documentsHolding('a\\\\b')));
        self::assertSame([], $ids($this->contentRows()->documentsHolding('"%"')));
    }

    public function testTheKeysWithAPublishedDocumentComeByFamilyThenIdThenLanguage(): void
    {
        $this->contentRows()->publish($this->key(2, 'product', 'fr_FR'), new ContentSnapshot('a', 'h', null));
        $this->contentRows()->publish($this->key(1, 'product', 'fr_FR'), new ContentSnapshot('a', 'h', null));
        $this->contentRows()->publish($this->key(1, 'product', 'en_US'), new ContentSnapshot('a', 'h', null));
        $this->contentRows()->publish($this->key(3, 'category', 'fr_FR'), new ContentSnapshot('a', 'h', null));
        $this->contentRows()->saveDraft($this->key(4, 'product', 'fr_FR'), 'only a draft', 'h', null, null, 1);
        $this->contentRows()->publish($this->key(5, 'product', 'fr_FR'), new ContentSnapshot('a', 'h', null));
        $this->contentRows()->takeOffline($this->key(5, 'product', 'fr_FR'));

        $keys = static fn (array $found): array => array_values(array_map(
            static fn (ContentKey $key): array => [$key->kind, $key->id - self::BASE, $key->locale],
            array_filter($found, static fn (ContentKey $key): bool => $key->id >= self::BASE),
        ));

        self::assertSame(
            [['category', 3, 'fr_FR'], ['product', 1, 'en_US'], ['product', 1, 'fr_FR'], ['product', 2, 'fr_FR']],
            $keys($this->contentRows()->withPublishedDocument([])),
        );
        self::assertSame([['category', 3, 'fr_FR'], ['product', 1, 'fr_FR'], ['product', 2, 'fr_FR']], $keys($this->contentRows()->withPublishedDocument(['fr_FR'])));
        self::assertSame([['product', 1, 'en_US']], $keys($this->contentRows()->withPublishedDocument(['it_IT', 'en_US'])));
        self::assertSame([], $keys($this->contentRows()->withPublishedDocument(['de_DE'])));
    }

    public function testTheDraftIsClaimedAtItsVersionAndARowNeverSavedIsAtZero(): void
    {
        $key = $this->key();

        self::assertSame(0, $this->contentRows()->claimDraft(null, null));
        self::assertSame(0, $this->contentRows()->claimDraft(null, 0));

        $this->contentRows()->saveDraft($key, 'draft', '<p>draft</p>', 4, null, 3);
        $row = $this->contentRows()->find($key);
        self::assertNotNull($row);

        self::assertSame(3, $this->contentRows()->claimDraft($row->id, null));
        self::assertSame(3, $this->contentRows()->claimDraft($row->id, 3));
    }

    public function testAClaimOnAVersionThatMovedIsRefusedAndTellsWhoWroteLast(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        // The row of another item first: the row claimed is not the first one the storage holds.
        $this->contentRows()->saveDraft($this->key(2), 'draft', '<p>draft</p>', 9, null, 7);
        $key = $this->key();
        $this->contentRows()->saveDraft($key, 'draft', '<p>draft</p>', 4, null, 3);
        $row = $this->contentRows()->find($key);
        self::assertNotNull($row);

        try {
            $this->contentRows()->claimDraft($row->id, 2);
            self::fail('A claim on a version that moved went through.');
        } catch (StaleDraftException $stale) {
            self::assertSame(2, $stale->readVersion);
            self::assertSame(3, $stale->currentVersion, 'The version of the row claimed, not of another row.');
            self::assertSame(4, $stale->updatedBy);
            self::assertSame('2026-06-01 10:00:00', $stale->updatedAt?->format('Y-m-d H:i:s'));
        }

        self::assertSame(0, $this->contentRows()->claimDraft(null, null));
        $this->expectException(StaleDraftException::class);
        $this->contentRows()->claimDraft(null, 1);
    }

    public function testAnImportCreatesTheRowAtVersionZero(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $key = $this->key();

        $this->contentRows()->overwrite($key, $this->imported('draft', 'online', new \DateTimeImmutable('2026-05-01 08:00:00'), new \DateTimeImmutable('2026-05-02 09:00:00')));

        $row = $this->contentRows()->find($key);

        self::assertSame('draft', $row?->draftDocument);
        self::assertSame('<p>draft</p>', $row->draftHtml);
        self::assertSame('{"d":1}', $row->draftProvenance);
        self::assertSame('online', $row->publishedDocument);
        self::assertSame('<p>online</p>', $row->publishedHtml);
        self::assertSame('{"p":1}', $row->publishedProvenance);
        self::assertSame(0, $row->draftVersion);
        self::assertNull($row->draftUpdatedBy);
        self::assertSame(['created' => '2026-06-01 10:00:00', 'updated' => '2026-05-02 09:00:00', 'published' => '2026-05-01 08:00:00'], $this->storedDates($key));
    }

    public function testAnImportOverARowMovesTheVersionAndKeepsWhatItDoesNotCarry(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $key = $this->key();
        $this->contentRows()->saveDraft($key, 'old', '<p>old</p>', 9, '{"old":1}', 5);
        $this->contentRows()->followSource($key, 'en_US', 'abc');
        $id = $this->contentRows()->find($key)?->id;
        self::mockTime('2026-06-05 10:00:00');

        $this->contentRows()->overwrite($key, $this->imported('new', null, null, new \DateTimeImmutable('2026-05-02 09:00:00')));

        $row = $this->contentRows()->find($key);

        self::assertSame($id, $row?->id);
        self::assertSame(1, $this->storedRowCount('product', self::BASE + 1));
        self::assertSame('new', $row->draftDocument);
        self::assertSame(6, $row->draftVersion);
        self::assertNull($row->publishedDocument);
        self::assertNull($row->publishedHtml);
        self::assertNull($row->publishedProvenance);
        self::assertNull($row->publishedAt);
        self::assertSame(9, $row->draftUpdatedBy);
        self::assertSame('en_US', $row->translatedFrom);
        self::assertSame('abc', $row->sourceFingerprint);
        self::assertSame(['created' => '2026-06-01 10:00:00', 'updated' => '2026-05-02 09:00:00', 'published' => null], $this->storedDates($key));
    }

    public function testRemovingAnItemRemovesEveryLanguageOfThatFamilyAndIdOnly(): void
    {
        $this->contentRows()->saveDraft($this->key(1, 'product', 'fr_FR'), 'a', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(1, 'product', 'en_US'), 'b', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(1, 'category', 'fr_FR'), 'c', 'h', null, null, 1);
        $this->contentRows()->saveDraft($this->key(2, 'product', 'fr_FR'), 'd', 'h', null, null, 1);

        $this->contentRows()->removeOfItem('product', self::BASE + 1);

        self::assertNull($this->contentRows()->find($this->key(1, 'product', 'fr_FR')));
        self::assertNull($this->contentRows()->find($this->key(1, 'product', 'en_US')));
        self::assertFalse($this->contentRows()->held('product', self::BASE + 1));
        self::assertSame('c', $this->contentRows()->find($this->key(1, 'category', 'fr_FR'))?->draftDocument);
        self::assertSame('d', $this->contentRows()->find($this->key(2, 'product', 'fr_FR'))?->draftDocument);
    }

    private function key(int $id = 1, string $type = 'product', string $locale = 'fr_FR'): ContentKey
    {
        return new ContentKey($type, self::BASE + $id, $locale);
    }

    private function imported(?string $draft, ?string $published, ?\DateTimeInterface $publishedAt, \DateTimeInterface $updatedAt): ImportedItemContent
    {
        return new ImportedItemContent(
            $draft,
            null === $draft ? null : '<p>'.$draft.'</p>',
            null === $draft ? null : '{"d":1}',
            $published,
            null === $published ? null : '<p>'.$published.'</p>',
            null === $published ? null : '{"p":1}',
            $publishedAt,
            $updatedAt,
        );
    }
}

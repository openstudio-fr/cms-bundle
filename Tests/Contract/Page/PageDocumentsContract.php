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

use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Page\Document\PageDocumentText;
use OpenStudio\CmsBundle\Page\Document\StoredPageDocument;

/**
 * The contract of the storage of the files of the pages, written once and run
 * with each adapter. It sets the conventions every aggregate of the storage
 * follows: texts per language with no fallback, four-byte characters stored
 * as they are, dates from the clock of the core, to the second, in the time
 * zone of PHP (decided on 2026-11-22).
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait PageDocumentsContract
{
    /** The stored name the last call to storedName() gave. */
    private string $lastName = '';

    abstract protected function documents(): PageDocuments;

    /** A page of the host a document may be attached to, a new one at each call. */
    abstract protected function aPage(): int;

    /**
     * `created_at` and `updated_at` of the row, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedDates(int $documentId): array;

    /** The rows of text of the document, whatever their language. */
    abstract protected function storedTextRows(int $documentId): int;

    public function testADocumentReadsBackAsItWasAdded(): void
    {
        $page = $this->aPage();
        $texts = [
            'fr_FR' => new PageDocumentText('Plan d’accès', 'Le plan, en couleur.'),
            'en_US' => new PageDocumentText('Map', null),
        ];
        $id = $this->documents()->add($page, $this->storedName('plan'), 'Plan accès.pdf', 'application/pdf', 1234, 3, $texts);

        self::assertEquals(
            new StoredPageDocument($id, $page, $this->lastName, 'Plan accès.pdf', 'application/pdf', 1234, 3, $texts),
            $this->documents()->find($id),
        );
    }

    public function testAnUnknownDocumentIsNotFound(): void
    {
        $id = $this->documents()->add($this->aPage(), $this->storedName('one'), 'one.pdf', 'application/pdf', 1, 1);

        self::assertNull($this->documents()->find($id + 1000));
    }

    public function testTheDocumentsOfAPageComeByPositionThenById(): void
    {
        $page = $this->aPage();
        $other = $this->aPage();
        $second = $this->documents()->add($page, $this->storedName('b'), 'b.pdf', 'application/pdf', 1, 2, ['fr_FR' => new PageDocumentText('B')]);
        $firstOfOne = $this->documents()->add($page, $this->storedName('a'), 'a.pdf', 'application/pdf', 1, 1, ['fr_FR' => new PageDocumentText('A')]);
        $secondOfOne = $this->documents()->add($page, $this->storedName('c'), 'c.pdf', 'application/pdf', 1, 1);
        $this->documents()->add($other, $this->storedName('d'), 'd.pdf', 'application/pdf', 1, 0);

        $documents = $this->documents()->ofPage($page);

        self::assertSame(
            [$firstOfOne, $secondOfOne, $second],
            array_map(static fn (StoredPageDocument $document): int => $document->id, $documents),
        );
        self::assertEquals(
            [['fr_FR' => new PageDocumentText('A')], [], ['fr_FR' => new PageDocumentText('B')]],
            array_map(static fn (StoredPageDocument $document): array => $document->texts, $documents),
            'Each document of the list with its own texts.',
        );
        self::assertSame([], $this->documents()->ofPage($this->aPage()));
    }

    public function testATextIsReadInItsLanguageWithNoFallback(): void
    {
        $id = $this->documents()->add($this->aPage(), $this->storedName('fr'), 'fr.pdf', 'application/pdf', 1, 1, ['fr_FR' => new PageDocumentText('Titre')]);
        $document = $this->documents()->find($id);

        self::assertNotNull($document);
        self::assertEquals(new PageDocumentText('Titre'), $document->textIn('fr_FR'));
        self::assertEquals(new PageDocumentText(), $document->textIn('en_US'));
    }

    public function testDescribingWritesOneLanguageAndReplacesWhatWasWrittenInIt(): void
    {
        $id = $this->documents()->add($this->aPage(), $this->storedName('text'), 'text.pdf', 'application/pdf', 1, 1, ['fr_FR' => new PageDocumentText('Titre', 'Texte')]);

        $this->documents()->describe($id, 'en_US', new PageDocumentText('Title', 'Text'));
        $this->documents()->describe($id, 'fr_FR', new PageDocumentText('Nouveau titre', null));

        self::assertEquals(
            ['fr_FR' => new PageDocumentText('Nouveau titre', null), 'en_US' => new PageDocumentText('Title', 'Text')],
            $this->documents()->find($id)?->texts,
        );

        $this->documents()->describe($id, 'en_US', new PageDocumentText());

        self::assertEquals(new PageDocumentText(), $this->documents()->find($id)?->textIn('en_US'));
    }

    public function testDescribingAnUnknownDocumentStoresNoText(): void
    {
        $id = $this->documents()->add($this->aPage(), $this->storedName('known'), 'known.pdf', 'application/pdf', 1, 1);

        $this->documents()->describe($id + 1000, 'fr_FR', new PageDocumentText('Orphelin'));

        self::assertSame(0, $this->storedTextRows($id + 1000));
        self::assertNull($this->documents()->find($id + 1000));
    }

    public function testFourByteCharactersReadBackAsTheyWereWritten(): void
    {
        $id = $this->documents()->add($this->aPage(), $this->storedName('emoji'), 'emoji.pdf', 'application/pdf', 1, 1, ['fr_FR' => new PageDocumentText('Plan 📷', 'Clef 𝄞')]);
        $this->documents()->describe($id, 'en_US', new PageDocumentText('Map 🗺️', '😀'));

        self::assertEquals(
            ['fr_FR' => new PageDocumentText('Plan 📷', 'Clef 𝄞'), 'en_US' => new PageDocumentText('Map 🗺️', '😀')],
            $this->documents()->find($id)?->texts,
        );
    }

    public function testAddingStampsBothDatesFromTheClockToTheSecondInTheZoneOfPhp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-03-14 14:09:26.535', new \DateTimeZone('UTC')));

        $id = $this->documents()->add($this->aPage(), $this->storedName('dated'), 'dated.pdf', 'application/pdf', 1, 1);
        $expected = (new \DateTimeImmutable('2026-03-14 14:09:26', new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
            ->format('Y-m-d H:i:s');

        self::assertSame([$expected, $expected], $this->storedDates($id));
    }

    public function testDescribingKeepsTheDatesOfTheDocument(): void
    {
        self::mockTime('2026-03-14 10:00:00');
        $id = $this->documents()->add($this->aPage(), $this->storedName('kept'), 'kept.pdf', 'application/pdf', 1, 1);
        $before = $this->storedDates($id);

        self::mockTime('2026-03-15 10:00:00');
        $this->documents()->describe($id, 'fr_FR', new PageDocumentText('Titre'));

        self::assertSame($before, $this->storedDates($id));
    }

    public function testRepositioningMovesAndStampsOnlyTheDocumentsWhosePositionChanges(): void
    {
        self::mockTime('2026-03-14 10:00:00');
        $page = $this->aPage();
        $stays = $this->documents()->add($page, $this->storedName('stays'), 'stays.pdf', 'application/pdf', 1, 1);
        $moves = $this->documents()->add($page, $this->storedName('moves'), 'moves.pdf', 'application/pdf', 1, 2);
        $added = $this->storedDates($moves);

        self::mockTime('2026-03-15 11:30:00');
        $this->documents()->reposition([$stays => 1, $moves => 5]);

        self::assertSame(1, $this->documents()->find($stays)?->position);
        self::assertSame(5, $this->documents()->find($moves)?->position);
        self::assertSame($added, $this->storedDates($stays));
        self::assertSame([$added[0], '2026-03-15 11:30:00'], $this->storedDates($moves));
    }

    public function testDeletingADocumentTakesItsTextsAndLeavesTheOthers(): void
    {
        $page = $this->aPage();
        $gone = $this->documents()->add($page, $this->storedName('gone'), 'gone.pdf', 'application/pdf', 1, 1, ['fr_FR' => new PageDocumentText('Parti'), 'en_US' => new PageDocumentText('Gone')]);
        $kept = $this->documents()->add($page, $this->storedName('kept'), 'kept.pdf', 'application/pdf', 1, 2, ['fr_FR' => new PageDocumentText('Gardé')]);

        $this->documents()->delete($gone);
        $this->documents()->delete($gone + 1000);

        self::assertNull($this->documents()->find($gone));
        self::assertSame(0, $this->storedTextRows($gone));
        self::assertEquals(['fr_FR' => new PageDocumentText('Gardé')], $this->documents()->find($kept)?->texts);
    }

    public function testTheStoredNameOfAFileIsUnique(): void
    {
        $name = $this->storedName('twice');
        $this->documents()->add($this->aPage(), $name, 'twice.pdf', 'application/pdf', 1, 1);

        $this->expectException(\Throwable::class);

        $this->documents()->add($this->aPage(), $name, 'twice.pdf', 'application/pdf', 1, 1);
    }

    private function storedName(string $slug): string
    {
        return $this->lastName = $slug.'-'.bin2hex(random_bytes(4)).'.pdf';
    }
}

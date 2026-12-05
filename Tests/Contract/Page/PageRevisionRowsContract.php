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
use OpenStudio\CmsBundle\Content\Editing\Revision;
use OpenStudio\CmsBundle\Page\Storage\PageRevisionRows;

/**
 * The contract of the storage of the versions of the pages, written once and run with each adapter: a revision
 * belongs to a page and a language and is only reached through them, the label tells a draft from a publication,
 * the document, the HTML and the provenance are the strings given, the lists come newest first then by id, and
 * the dates come from the clock of the core to the second.
 *
 * That the revisions go with their page is a key of the table: it is proved on the adapter that holds the table
 * of the pages. The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait PageRevisionRowsContract
{
    abstract protected function revisionRows(): PageRevisionRows;

    /** A page that exists in the storage under test, and its id. */
    abstract protected function aPage(): int;

    /**
     * `created_at` and `updated_at` of the revision, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedRevisionDates(int $id): array;

    /** The author of the revision, as the table holds it. */
    abstract protected function storedRevisionAuthor(int $id): ?int;

    public function testARevisionReadsBackAsItWasAdded(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->aPage();
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot('{"sections":[]}', '<p>a</p>', '{"by":"x"}'), 'draft', 7);

        $revisions = $this->revisionRows()->revisions($page, 'fr_FR', 'draft');

        self::assertCount(1, $revisions);
        self::assertSame('{"sections":[]}', $revisions[0]->snapshot->document);
        self::assertSame('<p>a</p>', $revisions[0]->snapshot->html);
        self::assertSame('{"by":"x"}', $revisions[0]->snapshot->provenance);
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:00:00'), $revisions[0]->date);
        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:00:00'], $this->storedRevisionDates($revisions[0]->id));
        self::assertSame(7, $this->storedRevisionAuthor($revisions[0]->id));
    }

    public function testARevisionWithNothingButItsKeyReadsNulls(): void
    {
        $page = $this->aPage();
        $this->revisionRows()->add($page, 'en_US', new ContentSnapshot(null, null, null), null, null);

        $revision = $this->revisionRows()->revisions($page, 'en_US', null)[0] ?? null;

        self::assertInstanceOf(Revision::class, $revision);
        self::assertNull($revision->snapshot->document);
        self::assertNull($revision->snapshot->html);
        self::assertNull($revision->snapshot->provenance);
        self::assertNull($this->storedRevisionAuthor($revision->id));
    }

    public function testTheDocumentTheHtmlAndTheProvenanceAreTheStringsGivenNeverDecoded(): void
    {
        $page = $this->aPage();
        $document = '{"a": "é \/ ü" ,  "b":[1, 2.50]}';
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot($document, "<p>é</p>\n  <p>ü</p>", 'not json at all'), null, null);

        $revision = $this->revisionRows()->revisions($page, 'fr_FR', null)[0];

        self::assertSame($document, $revision->snapshot->document);
        self::assertSame("<p>é</p>\n  <p>ü</p>", $revision->snapshot->html);
        self::assertSame('not json at all', $revision->snapshot->provenance);
    }

    public function testFourByteCharactersComeBackAsTheyWentIn(): void
    {
        $page = $this->aPage();
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot("{\"t\":\"Hi \u{1F600}\"}", "<p>\u{1F600}</p>", "{\"m\":\"\u{1F4F7}\"}"), 'draft', null);

        $revision = $this->revisionRows()->revisions($page, 'fr_FR', 'draft')[0];

        self::assertSame("{\"t\":\"Hi \u{1F600}\"}", $revision->snapshot->document);
        self::assertSame("<p>\u{1F600}</p>", $revision->snapshot->html);
        self::assertSame("{\"m\":\"\u{1F4F7}\"}", $revision->snapshot->provenance);
    }

    public function testThePublicationsAndTheDraftsAreToldApartByTheLabel(): void
    {
        $page = $this->aPage();
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot('{"p":1}', null, null), null, null);
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot('{"d":1}', null, null), 'draft', null);
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot('{"o":1}', null, null), 'other', null);
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot('{"x":1}', null, null), 'draft-old', null);
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot('{"y":1}', null, null), 'old-draft', null);

        self::assertSame(['{"p":1}'], $this->documents($this->revisionRows()->revisions($page, 'fr_FR', null)));
        self::assertSame(['{"d":1}'], $this->documents($this->revisionRows()->revisions($page, 'fr_FR', 'draft')));
        self::assertSame(['{"o":1}'], $this->documents($this->revisionRows()->revisions($page, 'fr_FR', 'other')));
        self::assertSame(['{"x":1}'], $this->documents($this->revisionRows()->revisions($page, 'fr_FR', 'draft-old')));
        self::assertSame([], $this->revisionRows()->revisions($page, 'fr_FR', 'missing'));
    }

    public function testAListWithNoLimitGivesEveryRevision(): void
    {
        $page = $this->aPage();

        foreach (range(1, 12) as $index) {
            $this->add($page, 'r'.$index);
        }

        self::assertCount(12, $this->revisionRows()->revisions($page, 'fr_FR', null));
        self::assertCount(11, $this->revisionRows()->revisions($page, 'fr_FR', null, 1));
        self::assertCount(2, $this->revisionRows()->revisions($page, 'fr_FR', null, 10));
    }

    public function testTheListComesNewestFirstThenByIdAndWithAnOffsetAndALimit(): void
    {
        $page = $this->aPage();
        self::mockTime('2026-06-01 10:00:00');
        $this->add($page, 'old');
        self::mockTime('2026-06-03 10:00:00');
        $this->add($page, 'new-a');
        $this->add($page, 'new-b');
        self::mockTime('2026-06-02 10:00:00');
        $this->add($page, 'middle');
        $order = ['new-b', 'new-a', 'middle', 'old'];

        self::assertSame($order, $this->documents($this->revisionRows()->revisions($page, 'fr_FR', null)));
        self::assertSame($order, $this->documents($this->revisionRows()->revisions($page, 'fr_FR', null, 0, null)));
        self::assertSame(['new-b', 'new-a'], $this->documents($this->revisionRows()->revisions($page, 'fr_FR', null, 0, 2)));
        self::assertSame(['middle', 'old'], $this->documents($this->revisionRows()->revisions($page, 'fr_FR', null, 2)));
        self::assertSame(['new-a', 'middle'], $this->documents($this->revisionRows()->revisions($page, 'fr_FR', null, 1, 2)));
        self::assertSame([], $this->revisionRows()->revisions($page, 'fr_FR', null, 4));
        self::assertSame([], $this->revisionRows()->revisions($page, 'fr_FR', null, 0, 0));
    }

    public function testTheListsOfAPageAndOfALanguageLeaveTheOthersOut(): void
    {
        $page = $this->aPage();
        $other = $this->aPage();
        $this->add($page, 'mine');
        $this->revisionRows()->add($page, 'en_US', new ContentSnapshot('english', null, null), null, null);
        $this->add($other, 'theirs');

        self::assertSame(['mine'], $this->documents($this->revisionRows()->revisions($page, 'fr_FR', null)));
        self::assertSame(['english'], $this->documents($this->revisionRows()->revisions($page, 'en_US', null)));
        self::assertSame(['theirs'], $this->documents($this->revisionRows()->revisions($other, 'fr_FR', null)));
        self::assertSame([], $this->revisionRows()->revisions($page, 'de_DE', null));
    }

    public function testARevisionIsOnlyFoundUnderItsOwnPageLanguageAndLabel(): void
    {
        $page = $this->aPage();
        $other = $this->aPage();
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot('kept', null, null), 'draft', null);
        $id = $this->revisionRows()->revisions($page, 'fr_FR', 'draft')[0]->id;

        self::assertSame('kept', $this->revisionRows()->find($page, 'fr_FR', 'draft', $id)?->snapshot->document);
        self::assertSame($id, $this->revisionRows()->find($page, 'fr_FR', 'draft', $id)->id);
        self::assertNull($this->revisionRows()->find($page, 'fr_FR', null, $id));
        self::assertNull($this->revisionRows()->find($page, 'fr_FR', 'other', $id));
        self::assertNull($this->revisionRows()->find($page, 'en_US', 'draft', $id));
        self::assertNull($this->revisionRows()->find($other, 'fr_FR', 'draft', $id));
        self::assertNull($this->revisionRows()->find($page, 'fr_FR', 'draft', $id + 1000));
    }

    public function testAPublicationIsOnlyFoundWithoutALabel(): void
    {
        $page = $this->aPage();
        $this->add($page, 'online');
        $id = $this->revisionRows()->revisions($page, 'fr_FR', null)[0]->id;

        self::assertNotNull($this->revisionRows()->find($page, 'fr_FR', null, $id));
        self::assertNull($this->revisionRows()->find($page, 'fr_FR', 'draft', $id));
    }

    public function testRemovingARevisionRemovesThatOneOnly(): void
    {
        $page = $this->aPage();
        $this->add($page, 'a');
        $this->add($page, 'b');
        $this->add($page, 'c');
        $ids = array_map(static fn (Revision $revision): int => $revision->id, $this->revisionRows()->revisions($page, 'fr_FR', null));

        $this->revisionRows()->remove($page, 'fr_FR', $ids[1]);

        self::assertSame(['c', 'a'], $this->documents($this->revisionRows()->revisions($page, 'fr_FR', null)));
        self::assertNull($this->revisionRows()->find($page, 'fr_FR', null, $ids[1]));

        $this->revisionRows()->remove($page, 'fr_FR', $ids[1]);

        self::assertCount(2, $this->revisionRows()->revisions($page, 'fr_FR', null));
    }

    public function testRemovingWithTheIdOfAnotherPageOrLanguageChangesNothing(): void
    {
        $page = $this->aPage();
        $other = $this->aPage();
        $this->add($page, 'mine');
        $this->revisionRows()->add($page, 'en_US', new ContentSnapshot('english', null, null), null, null);
        $mine = $this->revisionRows()->revisions($page, 'fr_FR', null)[0]->id;
        $english = $this->revisionRows()->revisions($page, 'en_US', null)[0]->id;

        $this->revisionRows()->remove($other, 'fr_FR', $mine);
        $this->revisionRows()->remove($page, 'en_US', $mine);
        $this->revisionRows()->remove($page, 'fr_FR', $english);

        self::assertSame(['mine'], $this->documents($this->revisionRows()->revisions($page, 'fr_FR', null)));
        self::assertSame(['english'], $this->documents($this->revisionRows()->revisions($page, 'en_US', null)));
    }

    private function add(int $page, string $document): void
    {
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot($document, null, null), null, null);
    }

    /**
     * @param list<Revision> $revisions
     *
     * @return list<string|null>
     */
    private function documents(array $revisions): array
    {
        return array_map(static fn (Revision $revision): ?string => $revision->snapshot->document, $revisions);
    }
}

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

namespace OpenStudio\CmsBundle\Tests\Contract\Content;

use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\Storage\ContentStepRows;
use OpenStudio\CmsBundle\Content\Editing\Storage\StepValues;
use OpenStudio\CmsBundle\Content\Editing\Storage\StoredStep;

/**
 * The contract of the storage of the steps of Undo, written once and run with each adapter: a step belongs to a
 * stack (kind, id, language) and is only reached through it, Undo plays the highest id not undone and Redo the
 * lowest undone, a stack keeps the latest steps it is told to, the documents are the strings given, and the dates
 * come from the clock of the core to the second. The stack of a page and the one of a product with the same id
 * are two. The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait ContentStepRowsContract
{
    abstract protected function stepRows(): ContentStepRows;

    /**
     * `created_at` and `updated_at` of the step, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedStepDates(int $id): array;

    /** The rows of step the table holds for a stack. */
    abstract protected function storedStepCount(ContentKey $key): int;

    public function testAStepReadsBackAsItWasAdded(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $key = ContentKey::page(5, 'fr_FR');
        $id = $this->stepRows()->add($key, new StepValues('add-section', 'sec-1', '{"b":1}', '{"pb":1}', '{"a":1}', '{"pa":1}', 9));
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertEquals(new StoredStep($id, 'add-section', 'sec-1', '{"b":1}', '{"pb":1}', '{"a":1}', '{"pa":1}', false, 9, $now, $now), $this->stepRows()->latestDone($key));
        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:00:00'], $this->storedStepDates($id));
    }

    public function testAStepWithNothingButItsActionReadsNulls(): void
    {
        $key = ContentKey::page(5, 'fr_FR');
        $this->stepRows()->add($key, new StepValues('clear', null, null, null, null, null, null));

        $step = $this->stepRows()->latestDone($key);

        self::assertNotNull($step);
        self::assertSame('clear', $step->action);
        self::assertNull($step->section);
        self::assertNull($step->documentBefore);
        self::assertNull($step->provenanceBefore);
        self::assertNull($step->documentAfter);
        self::assertNull($step->provenanceAfter);
        self::assertNull($step->createdBy);
    }

    public function testTheDocumentsAndTheMarksAreTheStringsGivenNeverDecoded(): void
    {
        $key = ContentKey::page(5, 'fr_FR');
        $this->stepRows()->add($key, new StepValues('edit', null, '{"a": "é \/ ü" ,  "b":[1, 2.50]}', 'not json', "{\"t\":\"\u{1F600}\"}", '', null));

        $step = $this->stepRows()->latestDone($key);

        self::assertSame('{"a": "é \/ ü" ,  "b":[1, 2.50]}', $step?->documentBefore);
        self::assertSame('not json', $step->provenanceBefore);
        self::assertSame("{\"t\":\"\u{1F600}\"}", $step->documentAfter);
        self::assertSame('', $step->provenanceAfter);
    }

    public function testUndoPlaysTheHighestIdNotUndoneWhateverTheDates(): void
    {
        $key = ContentKey::page(5, 'fr_FR');
        self::mockTime('2026-06-03 10:00:00');
        $first = $this->add($key, 'first');
        self::mockTime('2026-06-01 10:00:00');
        $second = $this->add($key, 'second');

        self::assertSame($second, $this->stepRows()->latestDone($key)?->id);

        $this->stepRows()->markUndone($key, $second, 'x');

        self::assertSame($first, $this->stepRows()->latestDone($key)?->id);

        $this->stepRows()->markUndone($key, $first, 'x');

        self::assertNull($this->stepRows()->latestDone($key));
    }

    public function testRedoPlaysTheLowestIdUndone(): void
    {
        $key = ContentKey::page(5, 'fr_FR');
        $first = $this->add($key, 'first');
        $second = $this->add($key, 'second');
        $third = $this->add($key, 'third');

        self::assertNull($this->stepRows()->firstUndone($key));

        $this->stepRows()->markUndone($key, $third, 'x');
        $this->stepRows()->markUndone($key, $second, 'x');

        self::assertSame($second, $this->stepRows()->firstUndone($key)?->id);
        self::assertSame($first, $this->stepRows()->latestDone($key)?->id);

        $this->stepRows()->markRedone($key, $second, 'y');

        self::assertSame($third, $this->stepRows()->firstUndone($key)?->id);
        self::assertSame($second, $this->stepRows()->latestDone($key)?->id);
    }

    public function testRedoPlaysTheLowestIdUndoneOfItsOwnStackWhateverTheDatesAndTheOthers(): void
    {
        $key = ContentKey::page(5, 'fr_FR');
        $others = [new ContentKey('product', 5, 'fr_FR'), ContentKey::page(6, 'fr_FR'), ContentKey::page(5, 'en_US')];

        foreach ($others as $other) {
            $this->stepRows()->markUndone($other, $this->add($other, 'foreign'), 'x');
        }

        self::mockTime('2026-06-01 10:00:00');
        $early = $this->add($key, 'early');
        self::mockTime('2026-06-03 10:00:00');
        $late = $this->add($key, 'late');
        $this->stepRows()->markUndone($key, $early, 'x');
        $this->stepRows()->markUndone($key, $late, 'x');

        self::assertSame($early, $this->stepRows()->firstUndone($key)?->id);
        self::assertSame('early', $this->stepRows()->firstUndone($key)->action);
    }

    public function testMarkingAStepUndoneRewritesItsDocumentFromBeforeAndNothingElse(): void
    {
        $key = ContentKey::page(5, 'fr_FR');
        self::mockTime('2026-06-01 10:00:00');
        $id = $this->stepRows()->add($key, new StepValues('edit', 's', 'before', 'pb', 'after', 'pa', 3));
        self::mockTime('2026-06-01 10:05:00');

        $this->stepRows()->markUndone($key, $id, 'normalised');
        $step = $this->stepRows()->firstUndone($key);

        self::assertNotNull($step);
        self::assertTrue($step->undone);
        self::assertSame('normalised', $step->documentBefore);
        self::assertSame('after', $step->documentAfter);
        self::assertSame('pb', $step->provenanceBefore);
        self::assertSame('pa', $step->provenanceAfter);
        self::assertSame('edit', $step->action);
        self::assertSame('s', $step->section);
        self::assertSame(3, $step->createdBy);
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:00:00'), $step->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:05:00'), $step->updatedAt);
        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:05:00'], $this->storedStepDates($id));
    }

    public function testMarkingAStepRedoneRewritesItsDocumentFromAfterAndNothingElse(): void
    {
        $key = ContentKey::page(5, 'fr_FR');
        self::mockTime('2026-06-01 10:00:00');
        $id = $this->stepRows()->add($key, new StepValues('edit', 's', 'before', 'pb', 'after', 'pa', 3));
        $this->stepRows()->markUndone($key, $id, 'before');
        self::mockTime('2026-06-01 10:09:00');

        $this->stepRows()->markRedone($key, $id, 'normalised');
        $step = $this->stepRows()->latestDone($key);

        self::assertNotNull($step);
        self::assertFalse($step->undone);
        self::assertSame('normalised', $step->documentAfter);
        self::assertSame('before', $step->documentBefore);
        self::assertSame('pb', $step->provenanceBefore);
        self::assertSame('pa', $step->provenanceAfter);
        self::assertNull($this->stepRows()->firstUndone($key));
        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:09:00'], $this->storedStepDates($id));
    }

    public function testAStackIsToldApartByKindIdAndLanguage(): void
    {
        $page = ContentKey::page(5, 'fr_FR');
        $product = new ContentKey('product', 5, 'fr_FR');
        $otherPage = ContentKey::page(6, 'fr_FR');
        $english = ContentKey::page(5, 'en_US');
        $mine = $this->add($page, 'page');
        $this->add($product, 'product');
        $this->add($otherPage, 'other');
        $this->add($english, 'english');

        self::assertSame($mine, $this->stepRows()->latestDone($page)?->id);
        self::assertSame('product', $this->stepRows()->latestDone($product)?->action);
        self::assertSame('other', $this->stepRows()->latestDone($otherPage)?->action);
        self::assertSame('english', $this->stepRows()->latestDone($english)?->action);
        self::assertNull($this->stepRows()->latestDone(new ContentKey('folder', 5, 'fr_FR')));
        self::assertNull($this->stepRows()->latestDone(ContentKey::page(5, 'de_DE')));
        self::assertNull($this->stepRows()->firstUndone($page));
    }

    public function testMarkingWithTheKeyOfAnotherStackChangesNothing(): void
    {
        $key = ContentKey::page(5, 'fr_FR');
        $id = $this->add($key, 'mine');

        $this->stepRows()->markUndone(new ContentKey('product', 5, 'fr_FR'), $id, 'x');
        $this->stepRows()->markUndone(ContentKey::page(6, 'fr_FR'), $id, 'x');
        $this->stepRows()->markUndone(ContentKey::page(5, 'en_US'), $id, 'x');

        $step = $this->stepRows()->latestDone($key);

        self::assertSame($id, $step?->id);
        self::assertFalse($step->undone);
        self::assertSame('before-mine', $step->documentBefore);

        $this->stepRows()->markUndone($key, $id, 'y');
        $this->stepRows()->markRedone(new ContentKey('product', 5, 'fr_FR'), $id, 'x');
        $this->stepRows()->markRedone(ContentKey::page(6, 'fr_FR'), $id, 'x');
        $this->stepRows()->markRedone(ContentKey::page(5, 'en_US'), $id, 'x');

        self::assertSame($id, $this->stepRows()->firstUndone($key)?->id);
        self::assertSame('after-mine', $this->stepRows()->firstUndone($key)->documentAfter);
    }

    public function testMarkingAnUnknownStepChangesNothingAndAddsNone(): void
    {
        $key = ContentKey::page(5, 'fr_FR');
        $id = $this->add($key, 'mine');

        $this->stepRows()->markUndone($key, $id + 1000, 'x');
        $this->stepRows()->markRedone($key, $id + 1000, 'x');

        self::assertSame(1, $this->storedStepCount($key));
        self::assertSame($id, $this->stepRows()->latestDone($key)?->id);
        self::assertNull($this->stepRows()->firstUndone($key));
    }

    public function testRemovingTheUndoneStepsKeepsTheOthersAndTheOtherStacks(): void
    {
        $key = ContentKey::page(5, 'fr_FR');
        $others = [ContentKey::page(6, 'fr_FR'), new ContentKey('product', 5, 'fr_FR'), ContentKey::page(5, 'en_US')];
        $foreign = [];

        foreach ($others as $other) {
            $foreign[] = $this->add($other, 'foreign');
            $this->stepRows()->markUndone($other, $foreign[\count($foreign) - 1], 'x');
        }

        $kept = $this->add($key, 'kept');
        $undoneA = $this->add($key, 'undone-a');
        $undoneB = $this->add($key, 'undone-b');
        $this->stepRows()->markUndone($key, $undoneA, 'x');
        $this->stepRows()->markUndone($key, $undoneB, 'x');

        self::assertSame(2, $this->stepRows()->removeUndone($key));
        self::assertSame(1, $this->storedStepCount($key));
        self::assertSame($kept, $this->stepRows()->latestDone($key)?->id);
        self::assertNull($this->stepRows()->firstUndone($key));

        foreach ($others as $index => $other) {
            self::assertSame($foreign[$index], $this->stepRows()->firstUndone($other)?->id);
        }

        self::assertSame(0, $this->stepRows()->removeUndone($key));
    }

    public function testAStackKeepsTheLatestStepsAndDropsTheOldestWhateverTheirState(): void
    {
        $key = ContentKey::page(5, 'fr_FR');
        $others = [ContentKey::page(6, 'fr_FR'), new ContentKey('product', 5, 'fr_FR'), ContentKey::page(5, 'en_US')];

        // The other stacks hold the lowest ids and as many steps: none of them is the stack asked about.
        foreach ($others as $other) {
            foreach (range(1, 5) as $index) {
                $this->add($other, 'foreign-'.$index);
            }
        }

        $ids = [];

        foreach (range(1, 5) as $index) {
            $ids[$index] = $this->add($key, 'step-'.$index);
        }

        $this->stepRows()->markUndone($key, $ids[1], 'x');
        $this->stepRows()->markUndone($key, $ids[5], 'x');

        self::assertSame(2, $this->stepRows()->keepLatest($key, 3));
        self::assertSame(3, $this->storedStepCount($key));
        self::assertSame($ids[4], $this->stepRows()->latestDone($key)?->id);
        self::assertSame($ids[5], $this->stepRows()->firstUndone($key)?->id);

        foreach ($others as $other) {
            self::assertSame(5, $this->storedStepCount($other));
        }
    }

    public function testAStackWithFewerStepsThanAskedKeepsThemWhateverTheOthersHold(): void
    {
        $key = ContentKey::page(5, 'fr_FR');
        $english = ContentKey::page(5, 'en_US');
        $this->add($key, 'a');
        $this->add($key, 'b');

        // The other stack of the same content holds the highest ids and more steps than asked.
        foreach (range(1, 8) as $index) {
            $this->add($english, 'foreign-'.$index);
        }

        self::assertSame(0, $this->stepRows()->keepLatest($key, 3));
        self::assertSame(2, $this->storedStepCount($key));
        self::assertSame(8, $this->storedStepCount($english));
    }

    public function testAStackWithNoMoreStepsThanAskedLosesNone(): void
    {
        $key = ContentKey::page(5, 'fr_FR');
        $this->add($key, 'a');
        $this->add($key, 'b');
        $this->add($key, 'c');

        self::assertSame(0, $this->stepRows()->keepLatest($key, 3));
        self::assertSame(0, $this->stepRows()->keepLatest($key, 10));
        self::assertSame(3, $this->storedStepCount($key));
        self::assertSame(2, $this->stepRows()->keepLatest($key, 1));
        self::assertSame('c', $this->stepRows()->latestDone($key)?->action);
        self::assertSame(1, $this->storedStepCount($key));
    }

    public function testTheStepsOfAContentGoInEveryLanguageAndOnlyForItsKindAndId(): void
    {
        $french = ContentKey::page(5, 'fr_FR');
        $english = ContentKey::page(5, 'en_US');
        $product = new ContentKey('product', 5, 'fr_FR');
        $otherPage = ContentKey::page(6, 'fr_FR');
        $this->add($french, 'a');
        $this->add($french, 'b');
        $this->add($english, 'c');
        $this->add($product, 'd');
        $this->add($otherPage, 'e');

        self::assertSame(3, $this->stepRows()->removeOfContent('page', 5));
        self::assertSame(0, $this->storedStepCount($french));
        self::assertSame(0, $this->storedStepCount($english));
        self::assertSame(1, $this->storedStepCount($product));
        self::assertSame(1, $this->storedStepCount($otherPage));
        self::assertSame(0, $this->stepRows()->removeOfContent('page', 5));
    }

    private function add(ContentKey $key, string $label): int
    {
        return $this->stepRows()->add($key, new StepValues($label, null, 'before-'.$label, null, 'after-'.$label, null, null));
    }
}

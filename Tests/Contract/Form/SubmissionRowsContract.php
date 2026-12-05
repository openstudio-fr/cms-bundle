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

namespace OpenStudio\CmsBundle\Tests\Contract\Form;

use OpenStudio\CmsBundle\Form\Storage\StoredSubmission;
use OpenStudio\CmsBundle\Form\Storage\SubmissionCriteria;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Form\Storage\SubmissionValues;

/**
 * The contract of the storage of the answers to the forms, written once and run with each adapter: an
 * answer belongs to a form and is only reached through it, its data is the string given, the lists come
 * newest first, the criteria add up, a status change leaves alone what already has the status, dates come
 * from the clock of the core to the second, and the answers go with their form.
 *
 * Four-byte characters are left out: the Thelia adapter spells them out through its model (the guard) and
 * the Symfony adapter stores them as they are.
 *
 * After a refusal a case only reads: on Thelia the test runs inside a transaction that the failed write
 * has marked. The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait SubmissionRowsContract
{
    abstract protected function submissionRows(): SubmissionRows;

    /** A form that exists in the storage under test, and its id. */
    abstract protected function aFormId(): int;

    /** Deletes the row of the form by the storage itself, as a core delete would: nothing of the port. */
    abstract protected function eraseFormRow(int $formId): void;

    /**
     * `created_at` and `updated_at` of the answer, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedSubmissionDates(int $id): array;

    /** The rows of answer of the form. */
    abstract protected function storedSubmissionRows(int $formId): int;

    public function testAnAnswerReadsBackAsItWasAdded(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $form = $this->aFormId();
        $id = $this->submissionRows()->add($form, new SubmissionValues('fr_FR', 'a@example.com', '[{"name":"a"}]', str_repeat('a', 64)));
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertEquals(new StoredSubmission($id, $form, 'fr_FR', 'a@example.com', '[{"name":"a"}]', str_repeat('a', 64), 'new', $now, $now), $this->submissionRows()->find($form, $id));
        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:00:00'], $this->storedSubmissionDates($id));
    }

    public function testAnAnswerWithNothingButItsLocaleReadsNulls(): void
    {
        $form = $this->aFormId();
        $answer = $this->submissionRows()->find($form, $this->submissionRows()->add($form, new SubmissionValues('en_US', null, null, null)));

        self::assertNotNull($answer);
        self::assertNull($answer->email);
        self::assertNull($answer->data);
        self::assertNull($answer->ipHash);
        self::assertSame('en_US', $answer->locale);
    }

    public function testTheDataIsTheStringGivenNeverDecodedNorChecked(): void
    {
        $form = $this->aFormId();
        $data = '{"a": "é \/ ü" ,  "b":[1, 2.50]}';
        $notJson = 'not json at all';
        $first = $this->submissionRows()->add($form, new SubmissionValues('en_US', null, $data, null));
        $second = $this->submissionRows()->add($form, new SubmissionValues('en_US', null, $notJson, null));

        self::assertSame($data, $this->submissionRows()->find($form, $first)?->data);
        self::assertSame($notJson, $this->submissionRows()->find($form, $second)?->data);
    }

    public function testAnAnswerIsOnlyFoundUnderItsOwnForm(): void
    {
        $form = $this->aFormId();
        $other = $this->aFormId();
        $id = $this->submissionRows()->add($form, new SubmissionValues('en_US', null, null, null));

        self::assertNotNull($this->submissionRows()->find($form, $id));
        self::assertNull($this->submissionRows()->find($other, $id));
        self::assertNull($this->submissionRows()->find($form, $id + 1000));
        self::assertSame([], $this->submissionRows()->selected($other, [$id]));
    }

    public function testSelectedGivesTheAnswersOfTheFormAmongTheIdsByIdOnce(): void
    {
        $form = $this->aFormId();
        $other = $this->aFormId();
        $a = $this->submissionRows()->add($form, new SubmissionValues('en_US', 'a@example.com', null, null));
        $b = $this->submissionRows()->add($form, new SubmissionValues('en_US', 'b@example.com', null, null));
        $c = $this->submissionRows()->add($form, new SubmissionValues('en_US', 'c@example.com', null, null));
        $foreign = $this->submissionRows()->add($other, new SubmissionValues('en_US', 'x@example.com', null, null));

        $selected = $this->submissionRows()->selected($form, [$c, $a, $c, $foreign, $c + 1000]);

        self::assertSame([$a, $c], array_map(static fn (StoredSubmission $answer): int => $answer->id, $selected));
        self::assertSame('c@example.com', $selected[1]->email);
        self::assertSame([], $this->submissionRows()->selected($form, []));
        self::assertNotSame($b, $selected[0]->id);
    }

    public function testAListComesNewestFirstThenByIdAndInPages(): void
    {
        $form = $this->aFormId();
        $ids = [];
        self::mockTime('2026-06-01 10:00:00');
        $ids['old'] = $this->add($form);
        self::mockTime('2026-06-03 10:00:00');
        $ids['new-a'] = $this->add($form);
        $ids['new-b'] = $this->add($form);
        self::mockTime('2026-06-02 10:00:00');
        $ids['middle'] = $this->add($form);
        $order = [$ids['new-b'], $ids['new-a'], $ids['middle'], $ids['old']];

        self::assertSame($order, $this->ids($this->submissionRows()->page($form, new SubmissionCriteria(), 1, 10)));
        self::assertSame(\array_slice($order, 0, 3), $this->ids($this->submissionRows()->page($form, new SubmissionCriteria(), 1, 3)));
        self::assertSame(\array_slice($order, 3), $this->ids($this->submissionRows()->page($form, new SubmissionCriteria(), 2, 3)));
        self::assertSame([], $this->ids($this->submissionRows()->page($form, new SubmissionCriteria(), 3, 3)));
        self::assertSame($order, $this->ids(iterator_to_array($this->submissionRows()->each($form, new SubmissionCriteria()), false)));
        self::assertSame(4, $this->submissionRows()->count($form));
        self::assertSame(4, $this->submissionRows()->count($form, new SubmissionCriteria()));
    }

    public function testTheListsAndTheCountsOfAFormLeaveTheOthersOut(): void
    {
        $form = $this->aFormId();
        $other = $this->aFormId();
        $mine = $this->add($form);
        $this->add($other);
        $this->add($other);

        self::assertSame(1, $this->submissionRows()->count($form));
        self::assertSame([$mine], $this->ids($this->submissionRows()->page($form, new SubmissionCriteria(), 1, 10)));
        self::assertSame([$mine], $this->ids(iterator_to_array($this->submissionRows()->each($form, new SubmissionCriteria()), false)));
        self::assertSame([$mine], array_keys(iterator_to_array($this->submissionRows()->dataOf($form, new SubmissionCriteria()))));
        self::assertSame(1, array_sum($this->submissionRows()->countsByDay($form, new SubmissionCriteria())));
    }

    public function testTheStatusesCriteriaKeepsTheStatusesNamed(): void
    {
        $form = $this->aFormId();
        $new = $this->add($form);
        $handled = $this->add($form);
        $archived = $this->add($form);
        $this->submissionRows()->changeStatus($form, [$handled], 'handled');
        $this->submissionRows()->changeStatus($form, [$archived], 'archived');

        $this->assertKept([$archived, $handled, $new], $form, new SubmissionCriteria(['new', 'handled', 'archived']));
        $this->assertKept([$handled, $new], $form, new SubmissionCriteria(['new', 'handled']));
        $this->assertKept([$archived], $form, new SubmissionCriteria(['archived']));
        $this->assertKept([], $form, new SubmissionCriteria([]));
        $this->assertKept([$archived, $handled, $new], $form, new SubmissionCriteria(null));
        $this->assertKept([], $form, new SubmissionCriteria(['unknown']));
    }

    public function testTheEmailCriteriaMatchesAPartOfTheAddressWithoutRegardToCase(): void
    {
        $form = $this->aFormId();
        $alice = $this->submissionRows()->add($form, new SubmissionValues('en_US', 'Alice.Martin@example.com', null, null));
        $bob = $this->submissionRows()->add($form, new SubmissionValues('en_US', 'bob@sample.org', null, null));
        $none = $this->submissionRows()->add($form, new SubmissionValues('en_US', null, null, null));

        $this->assertKept([$alice], $form, new SubmissionCriteria(email: 'alice.mar'));
        $this->assertKept([$alice], $form, new SubmissionCriteria(email: 'MARTIN@EXAMPLE'));
        $this->assertKept([$bob], $form, new SubmissionCriteria(email: 'sample.org'));
        $this->assertKept([], $form, new SubmissionCriteria(email: 'carol'));
        $this->assertKept([$none, $bob, $alice], $form, new SubmissionCriteria(email: ''));
    }

    public function testThePeriodCriteriaKeepsBothDaysWhateverTheTimeOfTheDatesGiven(): void
    {
        $form = $this->aFormId();
        self::mockTime('2026-06-01 23:59:59');
        $beforeFrom = $this->add($form);
        self::mockTime('2026-06-02 00:00:00');
        $firstSecond = $this->add($form);
        self::mockTime('2026-06-03 12:00:00');
        $middle = $this->add($form);
        self::mockTime('2026-06-04 23:59:59');
        $lastSecond = $this->add($form);
        self::mockTime('2026-06-05 00:00:00');
        $afterTo = $this->add($form);

        $from = new \DateTimeImmutable('2026-06-02 15:30:00');
        $to = new \DateTimeImmutable('2026-06-04 08:00:00');

        $this->assertKept([$lastSecond, $middle, $firstSecond], $form, new SubmissionCriteria(from: $from, to: $to));
        $this->assertKept([$afterTo, $lastSecond, $middle, $firstSecond], $form, new SubmissionCriteria(from: $from));
        $this->assertKept([$lastSecond, $middle, $firstSecond, $beforeFrom], $form, new SubmissionCriteria(to: $to));
        $this->assertKept([$middle], $form, new SubmissionCriteria(from: new \DateTimeImmutable('2026-06-03'), to: new \DateTimeImmutable('2026-06-03')));
    }

    public function testTheIdsCriteriaKeepsTheIdsNamedAndAnEmptyListKeepsNone(): void
    {
        $form = $this->aFormId();
        $a = $this->add($form);
        $b = $this->add($form);
        $this->add($form);

        $this->assertKept([$b, $a], $form, new SubmissionCriteria(ids: [$a, $b]));
        $this->assertKept([$a], $form, new SubmissionCriteria(ids: [$a, $a + 1000]));
        $this->assertKept([], $form, new SubmissionCriteria(ids: []));
    }

    public function testTheCriteriaAddUp(): void
    {
        $form = $this->aFormId();
        self::mockTime('2026-06-01 10:00:00');
        $oldHandled = $this->submissionRows()->add($form, new SubmissionValues('en_US', 'a@example.com', null, null));
        self::mockTime('2026-06-10 10:00:00');
        $newHandled = $this->submissionRows()->add($form, new SubmissionValues('en_US', 'a@example.com', null, null));
        $newNew = $this->submissionRows()->add($form, new SubmissionValues('en_US', 'a@example.com', null, null));
        $otherEmail = $this->submissionRows()->add($form, new SubmissionValues('en_US', 'z@example.org', null, null));
        $this->submissionRows()->changeStatus($form, [$oldHandled, $newHandled, $otherEmail], 'handled');

        $criteria = new SubmissionCriteria(['handled'], 'a@', new \DateTimeImmutable('2026-06-05'), null, [$oldHandled, $newHandled, $newNew, $otherEmail]);

        $this->assertKept([$newHandled], $form, $criteria);
        $this->assertKept([$otherEmail, $newHandled], $form, new SubmissionCriteria(['handled'], '', new \DateTimeImmutable('2026-06-05')));
        $this->assertKept([$newNew, $newHandled], $form, new SubmissionCriteria(null, 'a@', new \DateTimeImmutable('2026-06-05')));
        $this->assertKept([], $form, new SubmissionCriteria(['handled'], 'a@', new \DateTimeImmutable('2026-06-05'), null, [$oldHandled, $newNew]));
    }

    public function testTheCriteriaCanBeChangedByStatusesAndIds(): void
    {
        $criteria = new SubmissionCriteria(['new'], 'a', new \DateTimeImmutable('2026-06-01'), new \DateTimeImmutable('2026-06-02'), [1]);

        self::assertEquals(new SubmissionCriteria(['archived'], 'a', new \DateTimeImmutable('2026-06-01'), new \DateTimeImmutable('2026-06-02'), [1]), $criteria->withStatuses(['archived']));
        self::assertEquals(new SubmissionCriteria(['new'], 'a', new \DateTimeImmutable('2026-06-01'), new \DateTimeImmutable('2026-06-02'), null), $criteria->withIds(null));
    }

    public function testTheCountsOfEachDayComeOldestFirstWithoutTheDaysWithNone(): void
    {
        $form = $this->aFormId();
        self::mockTime('2026-06-03 23:59:59');
        $late = $this->add($form);
        $this->add($form);
        self::mockTime('2026-06-01 00:00:00');
        $this->add($form);
        self::mockTime('2026-06-07 12:00:00');
        $this->add($form);
        $this->submissionRows()->changeStatus($form, [$late], 'archived');

        self::assertSame(['2026-06-01' => 1, '2026-06-03' => 2, '2026-06-07' => 1], $this->submissionRows()->countsByDay($form, new SubmissionCriteria()));
        self::assertSame(['2026-06-03' => 1], $this->submissionRows()->countsByDay($form, new SubmissionCriteria(['archived'])));
        self::assertSame(['2026-06-03' => 1, '2026-06-07' => 1], $this->submissionRows()->countsByDay($form, new SubmissionCriteria(null, '', new \DateTimeImmutable('2026-06-02'), null, [$late, $late + 3])));
        self::assertSame([], $this->submissionRows()->countsByDay($form, new SubmissionCriteria([])));
    }

    public function testTheDataComesByIdAscendingAsStoredNullIncluded(): void
    {
        $form = $this->aFormId();
        self::mockTime('2026-06-01 10:00:00');
        $a = $this->submissionRows()->add($form, new SubmissionValues('en_US', 'a@example.com', '{"a":1}', null));
        self::mockTime('2026-06-05 10:00:00');
        $b = $this->submissionRows()->add($form, new SubmissionValues('en_US', 'b@example.com', null, null));
        self::mockTime('2026-06-03 10:00:00');
        $c = $this->submissionRows()->add($form, new SubmissionValues('en_US', 'c@example.com', '{"c":3}', null));

        self::assertSame([$a => '{"a":1}', $b => null, $c => '{"c":3}'], iterator_to_array($this->submissionRows()->dataOf($form, new SubmissionCriteria())));
        self::assertSame([$a => '{"a":1}', $c => '{"c":3}'], iterator_to_array($this->submissionRows()->dataOf($form, new SubmissionCriteria(email: 'example', ids: [$a, $c]))));
        self::assertSame([], iterator_to_array($this->submissionRows()->dataOf($form, new SubmissionCriteria([]))));
    }

    public function testMoreAnswersThanABatchAreAllReadOnceAndInOrderWhateverArrivesMeanwhile(): void
    {
        $form = $this->aFormId();
        $expected = [];

        for ($i = 0; $i <= SubmissionRows::BATCH; ++$i) {
            self::mockTime(date('Y-m-d H:i:s', 1_780_000_000 + $i));
            $expected[] = $this->submissionRows()->add($form, new SubmissionValues('en_US', null, '{"i":'.$i.'}', null));
        }

        $data = iterator_to_array($this->submissionRows()->dataOf($form, new SubmissionCriteria()));
        self::assertSame($expected, array_keys($data));
        self::assertSame('{"i":'.SubmissionRows::BATCH.'}', $data[$expected[SubmissionRows::BATCH]]);

        $seen = [];

        foreach ($this->submissionRows()->each($form, new SubmissionCriteria()) as $answer) {
            $seen[] = $answer->id;

            if (1 === \count($seen)) {
                // The newest of all, arriving between two batches: it would shift a read by offset.
                self::mockTime(date('Y-m-d H:i:s', 1_790_000_000));
                $this->submissionRows()->add($form, new SubmissionValues('en_US', null, null, null));
            }
        }

        self::assertSame(array_reverse($expected), $seen);
        self::assertSame(SubmissionRows::BATCH + 2, $this->submissionRows()->count($form));
    }

    public function testAStatusChangeLeavesAloneWhatAlreadyHasTheStatus(): void
    {
        $form = $this->aFormId();
        self::mockTime('2026-06-01 10:00:00');
        $a = $this->add($form);
        $b = $this->add($form);
        $c = $this->add($form);
        self::mockTime('2026-06-02 10:00:00');
        self::assertSame(1, $this->submissionRows()->changeStatus($form, [$a], 'handled'));
        self::mockTime('2026-06-03 11:30:00');

        self::assertSame(1, $this->submissionRows()->changeStatus($form, [$a, $b, $b], 'handled'), 'The one already handled is not counted, a repeated id counts once.');

        $changed = $this->submissionRows()->find($form, $b);
        self::assertNotNull($changed);
        self::assertSame('handled', $changed->status);
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:00:00'), $changed->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-06-03 11:30:00'), $changed->updatedAt);
        self::assertSame(['2026-06-01 10:00:00', '2026-06-03 11:30:00'], $this->storedSubmissionDates($b));
        self::assertSame(['2026-06-01 10:00:00', '2026-06-02 10:00:00'], $this->storedSubmissionDates($a), 'An answer that already had the status keeps its dates.');
        self::assertSame('new', $this->submissionRows()->find($form, $c)?->status);
        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:00:00'], $this->storedSubmissionDates($c));
        self::assertSame(0, $this->submissionRows()->changeStatus($form, [], 'archived'));
    }

    public function testAStatusChangeReachesNoAnswerOfAnotherForm(): void
    {
        $form = $this->aFormId();
        $other = $this->aFormId();
        $mine = $this->add($form);
        $foreign = $this->add($other);

        self::assertSame(1, $this->submissionRows()->changeStatus($form, [$mine, $foreign, $foreign + 1000], 'archived'));
        self::assertSame('archived', $this->submissionRows()->find($form, $mine)?->status);
        self::assertSame('new', $this->submissionRows()->find($other, $foreign)?->status);
    }

    public function testRemovingDeletesTheAnswersNamedOfTheFormAndCountsThem(): void
    {
        $form = $this->aFormId();
        $other = $this->aFormId();
        $a = $this->add($form);
        $b = $this->add($form);
        $c = $this->add($form);
        $foreign = $this->add($other);

        self::assertSame(2, $this->submissionRows()->remove($form, [$a, $b, $b, $foreign, $foreign + 1000]));

        self::assertSame([$c], $this->ids($this->submissionRows()->page($form, new SubmissionCriteria(), 1, 10)));
        self::assertNotNull($this->submissionRows()->find($other, $foreign));
        self::assertSame(0, $this->submissionRows()->remove($form, []));
        self::assertSame(1, $this->storedSubmissionRows($form));
    }

    public function testTheAnswersOlderThanADateAreCountedThenDeletedTheDateItselfLeftOut(): void
    {
        $form = $this->aFormId();
        $other = $this->aFormId();
        self::mockTime('2026-06-01 10:00:00');
        $this->add($form);
        $this->add($other);
        self::mockTime('2026-06-02 09:59:59');
        $this->add($form);
        self::mockTime('2026-06-02 10:00:00');
        $edge = $this->add($form);
        self::mockTime('2026-06-03 10:00:00');
        $this->add($form);
        $cutoff = new \DateTimeImmutable('2026-06-02 10:00:00');

        self::assertSame(2, $this->submissionRows()->countCreatedBefore($form, $cutoff));
        self::assertSame(4, $this->storedSubmissionRows($form), 'Counting deletes nothing.');
        self::assertSame(2, $this->submissionRows()->removeCreatedBefore($form, $cutoff));
        self::assertSame(2, $this->storedSubmissionRows($form));
        self::assertNotNull($this->submissionRows()->find($form, $edge));
        self::assertSame(1, $this->submissionRows()->countCreatedBefore($other, new \DateTimeImmutable('2026-06-30')), 'The answers of another form stay.');
        self::assertSame(0, $this->submissionRows()->removeCreatedBefore($form, new \DateTimeImmutable('2000-01-01')));
    }

    public function testTheCountsOfEveryFormAndSinceADate(): void
    {
        $form = $this->aFormId();
        $other = $this->aFormId();
        $before = $this->submissionRows()->countAll();
        $beforeSince = $this->submissionRows()->countSince(new \DateTimeImmutable('2026-06-02 10:00:00'));
        self::mockTime('2026-06-02 09:59:59');
        $this->add($form);
        self::mockTime('2026-06-02 10:00:00');
        $this->add($other);
        self::mockTime('2026-06-05 10:00:00');
        $this->add($form);

        self::assertSame($before + 3, $this->submissionRows()->countAll());
        self::assertSame($beforeSince + 2, $this->submissionRows()->countSince(new \DateTimeImmutable('2026-06-02 10:00:00')));
    }

    public function testTheAnswersGoWithTheirFormAndOnlyWithIt(): void
    {
        $form = $this->aFormId();
        $other = $this->aFormId();
        $this->add($form);
        $this->add($form);
        $kept = $this->add($other);

        $this->eraseFormRow($form);

        self::assertSame(0, $this->storedSubmissionRows($form));
        self::assertSame(0, $this->submissionRows()->count($form));
        self::assertNotNull($this->submissionRows()->find($other, $kept));
    }

    public function testAnAnswerOfAFormThatDoesNotExistIsRefused(): void
    {
        $form = $this->aFormId();
        $this->eraseFormRow($form);

        $this->expectException(\Throwable::class);

        $this->submissionRows()->add($form, new SubmissionValues('en_US', null, null, null));
    }

    private function add(int $formId): int
    {
        return $this->submissionRows()->add($formId, new SubmissionValues('en_US', null, null, null));
    }

    /**
     * @param list<StoredSubmission> $answers
     *
     * @return list<int>
     */
    private function ids(array $answers): array
    {
        return array_map(static fn (StoredSubmission $answer): int => $answer->id, $answers);
    }

    /**
     * What the criteria keep, newest first, read by the count, the page, the export and the data.
     *
     * @param list<int> $expected
     */
    private function assertKept(array $expected, int $formId, SubmissionCriteria $criteria): void
    {
        $rows = $this->submissionRows();

        self::assertSame(\count($expected), $rows->count($formId, $criteria), 'count');
        self::assertSame($expected, $this->ids($rows->page($formId, $criteria, 1, 100)), 'page');
        self::assertSame($expected, $this->ids(iterator_to_array($rows->each($formId, $criteria), false)), 'each');

        $byId = $expected;
        sort($byId);
        self::assertSame($byId, array_keys(iterator_to_array($rows->dataOf($formId, $criteria))), 'dataOf');
    }
}

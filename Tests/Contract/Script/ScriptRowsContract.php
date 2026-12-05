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

namespace OpenStudio\CmsBundle\Tests\Contract\Script;

use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Script\Storage\ScriptValues;
use OpenStudio\CmsBundle\Script\Storage\StoredScript;

/**
 * The contract of the storage of the snippets, written once and run with each
 * adapter: every value read back as written, the order of the rows, the active
 * ones of a place, the dates from the clock of the core.
 *
 * Four-byte characters are left out: the Thelia connection and the Symfony one
 * do not store them alike (see "Settled with the tests (step 4)", lot E).
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait ScriptRowsContract
{
    abstract protected function scriptRows(): ScriptRows;

    /**
     * `created_at` and `updated_at` of the row, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedScriptDates(int $id): array;

    public function testASnippetReadsBackWithEveryValueItWasGiven(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $id = $this->scriptRows()->add(new ScriptValues('Matomo', 'body_end', 'analytics', true, '<script>track("é");</script>', 'Added by the agency'), 7);
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertEquals(
            new StoredScript($id, 'Matomo', 'body_end', 'analytics', true, '<script>track("é");</script>', 'Added by the agency', 7, 7, $now, $now),
            $this->scriptRows()->find($id),
        );
    }

    public function testAbsentValuesReadAsNullAndAnInactiveSnippetAsFalse(): void
    {
        $id = $this->scriptRows()->add(new ScriptValues('Bare', 'head', null, false, null, null), null);
        $row = $this->scriptRows()->find($id);

        self::assertInstanceOf(StoredScript::class, $row);
        self::assertSame([null, false, null, null, null, null], [$row->consentCategory, $row->active, $row->content, $row->note, $row->createdBy, $row->updatedBy]);
    }

    public function testAnEmptyTextIsNotANull(): void
    {
        $id = $this->scriptRows()->add(new ScriptValues('Empty', 'head', '', true, '', ''), 1);
        $row = $this->scriptRows()->find($id);

        self::assertInstanceOf(StoredScript::class, $row);
        self::assertSame(['', '', ''], [$row->consentCategory, $row->content, $row->note]);
    }

    public function testALongTextAndAccentsComeBackAsTheyWentIn(): void
    {
        $content = str_repeat('<!-- été -->', 20000);
        $id = $this->scriptRows()->add(new ScriptValues('Long', 'head', null, true, $content, null), 1);

        self::assertSame($content, $this->scriptRows()->find($id)?->content);
    }

    public function testAnUnknownSnippetIsNotFoundAndChangesNothing(): void
    {
        $id = $this->scriptRows()->add($this->values('Known'), 1);
        $unknown = $id + 1000;

        $this->scriptRows()->change($unknown, $this->values('Ghost'), 2);
        $this->scriptRows()->remove($unknown);

        self::assertNull($this->scriptRows()->find($unknown));
        self::assertSame('Known', $this->scriptRows()->find($id)?->title);
        self::assertSame([], array_filter($this->scriptRows()->all(), static fn (StoredScript $row): bool => 'Ghost' === $row->title));
    }

    public function testEverySnippetComesInTheOrderItWasAdded(): void
    {
        $third = $this->scriptRows()->add($this->values('Third'), 1);
        $first = $this->scriptRows()->add($this->values('First'), 1);
        $second = $this->scriptRows()->add($this->values('Second'), 1);

        self::assertSame([$third, $first, $second], array_values(array_intersect(
            array_map(static fn (StoredScript $row): int => $row->id, $this->scriptRows()->all()),
            [$third, $first, $second],
        )));
    }

    public function testTheActiveSnippetsOfAPlaceComeInTheOrderTheyWereAdded(): void
    {
        $place = 'place-'.bin2hex(random_bytes(3));
        $other = 'other-'.bin2hex(random_bytes(3));
        $second = $this->scriptRows()->add(new ScriptValues('Second', $place, null, true, 'b', null), 1);
        $this->scriptRows()->add(new ScriptValues('Off', $place, null, false, 'x', null), 1);
        $this->scriptRows()->add(new ScriptValues('Elsewhere', $other, null, true, 'y', null), 1);
        $third = $this->scriptRows()->add(new ScriptValues('Third', $place, null, true, 'c', null), 1);

        self::assertSame([$second, $third], array_map(static fn (StoredScript $row): int => $row->id, $this->scriptRows()->activeIn($place)));
        self::assertSame([], $this->scriptRows()->activeIn('nowhere-'.bin2hex(random_bytes(3))));
    }

    public function testChangingRewritesEveryValueAndKeepsTheCreatorAndTheCreationDate(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $id = $this->scriptRows()->add(new ScriptValues('Before', 'head', 'analytics', false, 'old', 'old note'), 3);

        self::mockTime('2026-06-02 11:30:00');
        $this->scriptRows()->change($id, new ScriptValues('After', 'body_start', null, true, 'new', null), 9);

        self::assertEquals(
            new StoredScript($id, 'After', 'body_start', null, true, 'new', null, 3, 9, new \DateTimeImmutable('2026-06-01 10:00:00'), new \DateTimeImmutable('2026-06-02 11:30:00')),
            $this->scriptRows()->find($id),
        );
    }

    public function testChangingOneSnippetLeavesTheOthers(): void
    {
        $changed = $this->scriptRows()->add($this->values('Changed'), 1);
        $kept = $this->scriptRows()->add($this->values('Kept'), 1);

        $this->scriptRows()->change($changed, $this->values('Changed again'), 2);

        self::assertSame(['Changed again', 'Kept'], [$this->scriptRows()->find($changed)?->title, $this->scriptRows()->find($kept)?->title]);
        self::assertSame(1, $this->scriptRows()->find($kept)?->updatedBy);
    }

    public function testRemovingTakesOnlyThatSnippetAway(): void
    {
        $gone = $this->scriptRows()->add($this->values('Gone'), 1);
        $kept = $this->scriptRows()->add($this->values('Kept'), 1);

        $this->scriptRows()->remove($gone);

        self::assertNull($this->scriptRows()->find($gone));
        self::assertNotNull($this->scriptRows()->find($kept));
    }

    public function testAddingStampsBothDatesAndChangingOnlyTheUpdate(): void
    {
        self::mockTime('2026-04-01 09:00:00');
        $id = $this->scriptRows()->add($this->values('Dated'), 1);

        self::assertSame(['2026-04-01 09:00:00', '2026-04-01 09:00:00'], $this->storedScriptDates($id));

        self::mockTime('2026-04-02 10:30:00');
        $this->scriptRows()->change($id, $this->values('Dated again'), 1);

        self::assertSame(['2026-04-01 09:00:00', '2026-04-02 10:30:00'], $this->storedScriptDates($id));
    }

    private function values(string $title): ScriptValues
    {
        return new ScriptValues($title, 'head', null, true, '<script></script>', null);
    }
}

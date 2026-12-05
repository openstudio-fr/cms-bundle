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

use OpenStudio\CmsBundle\Form\Storage\ThrottleCounter;
use OpenStudio\CmsBundle\Form\ThrottleScope;

/**
 * The contract of the counters of the rate limit, written once and run with each adapter: one counter per
 * scope and subject, a fixed window that opens with the first hit and does not move while it lasts, a hit at or
 * after the closing that opens a new window at one, closed counters counted then dropped. What the race
 * between two processes adds (two concurrent hits never both pass) is proved apart, on a real database
 * with real processes (`SenderBurstTest`, `ThrottleRaceTest`).
 *
 * The date given is the instant of the hit, never read from the clock of the database. The window renewal
 * after expiry, with no test before this one, is played by `testAHitAtTheClosingOfTheWindowOpensANewOne`
 * and the two cases that follow.
 */
trait ThrottleCounterContract
{
    abstract protected function counter(): ThrottleCounter;

    /**
     * The hits and the closing of the window of the counter, as stored; null when there is no row.
     *
     * @return array{int, string}|null
     */
    abstract protected function storedCounter(ThrottleScope $scope, string $subject): ?array;

    /** How many rows the table holds, whatever the scope. */
    abstract protected function storedCounters(): int;

    public function testTheFirstHitCountsOneAndOpensTheWindow(): void
    {
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertSame(1, $this->counter()->hit(ThrottleScope::Sender, 'subject-a', $now, 60));
        self::assertSame([1, '2026-06-01 10:01:00'], $this->storedCounter(ThrottleScope::Sender, 'subject-a'));
    }

    public function testTheHitsInsideTheWindowCountOnAndLeaveItsClosingWhereItWas(): void
    {
        $this->counter()->hit(ThrottleScope::Sender, 'subject-a', new \DateTimeImmutable('2026-06-01 10:00:00'), 60);

        self::assertSame(2, $this->counter()->hit(ThrottleScope::Sender, 'subject-a', new \DateTimeImmutable('2026-06-01 10:00:30'), 60));
        self::assertSame(3, $this->counter()->hit(ThrottleScope::Sender, 'subject-a', new \DateTimeImmutable('2026-06-01 10:00:59'), 3600), 'The window of the first hit stays, whatever length a later hit asks for.');
        self::assertSame([3, '2026-06-01 10:01:00'], $this->storedCounter(ThrottleScope::Sender, 'subject-a'));
    }

    public function testAHitAtTheClosingOfTheWindowOpensANewOne(): void
    {
        $this->counter()->hit(ThrottleScope::Sender, 'subject-a', new \DateTimeImmutable('2026-06-01 10:00:00'), 60);
        $this->counter()->hit(ThrottleScope::Sender, 'subject-a', new \DateTimeImmutable('2026-06-01 10:00:10'), 60);

        self::assertSame(1, $this->counter()->hit(ThrottleScope::Sender, 'subject-a', new \DateTimeImmutable('2026-06-01 10:01:00'), 120), 'At the closing instant the window is closed.');
        self::assertSame([1, '2026-06-01 10:03:00'], $this->storedCounter(ThrottleScope::Sender, 'subject-a'));
        self::assertSame(2, $this->counter()->hit(ThrottleScope::Sender, 'subject-a', new \DateTimeImmutable('2026-06-01 10:02:59'), 120));
    }

    public function testAHitLongAfterTheClosingOpensANewWindowAtOne(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->counter()->hit(ThrottleScope::Receipt, 'subject-a', new \DateTimeImmutable('2026-06-01 10:00:00'), 60);
        }

        self::assertSame(1, $this->counter()->hit(ThrottleScope::Receipt, 'subject-a', new \DateTimeImmutable('2026-06-05 08:00:00'), 60));
        self::assertSame([1, '2026-06-05 08:01:00'], $this->storedCounter(ThrottleScope::Receipt, 'subject-a'));
    }

    public function testTheCountersOfAnotherScopeOrSubjectAreApart(): void
    {
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertSame(1, $this->counter()->hit(ThrottleScope::Sender, 'subject-a', $now, 60));
        self::assertSame(2, $this->counter()->hit(ThrottleScope::Sender, 'subject-a', $now, 60));
        self::assertSame(1, $this->counter()->hit(ThrottleScope::Receipt, 'subject-a', $now, 60));
        self::assertSame(1, $this->counter()->hit(ThrottleScope::Sender, 'subject-b', $now, 600));
        self::assertSame(3, $this->counter()->hit(ThrottleScope::Sender, 'subject-a', $now, 60));

        self::assertSame([3, '2026-06-01 10:01:00'], $this->storedCounter(ThrottleScope::Sender, 'subject-a'));
        self::assertSame([1, '2026-06-01 10:01:00'], $this->storedCounter(ThrottleScope::Receipt, 'subject-a'));
        self::assertSame([1, '2026-06-01 10:10:00'], $this->storedCounter(ThrottleScope::Sender, 'subject-b'));
        self::assertNull($this->storedCounter(ThrottleScope::Stamp, 'subject-a'));
        self::assertSame(3, $this->storedCounters());
    }

    public function testTheSubjectIsStoredAsGivenAndTheCountsOfTwoSubjectsDoNotMeet(): void
    {
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');
        $one = hash('sha256', 'one');
        $two = hash('sha256', 'two');

        $this->counter()->hit(ThrottleScope::Stamp, $one, $now, 60);

        self::assertSame([1, '2026-06-01 10:01:00'], $this->storedCounter(ThrottleScope::Stamp, $one));
        self::assertSame(1, $this->counter()->hit(ThrottleScope::Stamp, $two, $now, 60));
        self::assertSame(2, $this->counter()->hit(ThrottleScope::Stamp, $one, $now, 60));
    }

    public function testTheClosedCountersAreCountedThenDroppedTheOnesStillOpenStay(): void
    {
        $this->counter()->hit(ThrottleScope::Sender, 'closed', new \DateTimeImmutable('2026-06-01 10:00:00'), 60);
        $this->counter()->hit(ThrottleScope::Receipt, 'closing-now', new \DateTimeImmutable('2026-06-01 10:00:30'), 30);
        $this->counter()->hit(ThrottleScope::Stamp, 'open', new \DateTimeImmutable('2026-06-01 10:00:30'), 31);
        $now = new \DateTimeImmutable('2026-06-01 10:01:00');
        $before = $this->storedCounters();

        self::assertSame(2, $this->counter()->countClosed($now));
        self::assertSame($before, $this->storedCounters(), 'Counting drops nothing.');
        self::assertSame(2, $this->counter()->removeClosed($now));

        self::assertSame($before - 2, $this->storedCounters());
        self::assertNull($this->storedCounter(ThrottleScope::Sender, 'closed'));
        self::assertNull($this->storedCounter(ThrottleScope::Receipt, 'closing-now'));
        self::assertNotNull($this->storedCounter(ThrottleScope::Stamp, 'open'));
        self::assertSame(0, $this->counter()->removeClosed($now));
        self::assertSame(0, $this->counter()->countClosed($now));
    }
}

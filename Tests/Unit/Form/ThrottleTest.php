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

namespace OpenStudio\CmsBundle\Tests\Unit\Form;

use OpenStudio\CmsBundle\Form\Throttle;
use OpenStudio\CmsBundle\Form\ThrottleScope;
use PHPUnit\Framework\TestCase;
use OpenStudio\CmsBundle\Tests\Support\InMemoryThrottleCounter;

final class ThrottleTest extends TestCase
{
    private InMemoryThrottleCounter $counters;

    private Throttle $throttle;

    protected function setUp(): void
    {
        $this->counters = new InMemoryThrottleCounter();
        $this->throttle = new Throttle($this->counters, 'secret');
    }

    public function testAHitIsWithinTheLimitUpToTheLimit(): void
    {
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertTrue($this->throttle->hit(ThrottleScope::Sender, 'a', 2, 60, $now));
        self::assertTrue($this->throttle->hit(ThrottleScope::Sender, 'a', 2, 60, $now));
        self::assertFalse($this->throttle->hit(ThrottleScope::Sender, 'a', 2, 60, $now));
    }

    public function testTheScopeAndTheSubjectKeepTheCountersApart(): void
    {
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertTrue($this->throttle->hit(ThrottleScope::Sender, 'a', 1, 60, $now));
        self::assertTrue($this->throttle->hit(ThrottleScope::Receipt, 'a', 1, 60, $now));
        self::assertTrue($this->throttle->hit(ThrottleScope::Sender, 'b', 1, 60, $now));
        self::assertFalse($this->throttle->hit(ThrottleScope::Sender, 'a', 1, 60, $now));
        self::assertSame(3, $this->counters->counters());
    }

    public function testAWindowOfNoSecondIsOneSecondLong(): void
    {
        self::assertTrue($this->throttle->hit(ThrottleScope::Stamp, 'a', 1, 0, new \DateTimeImmutable('2026-06-01 10:00:00')));
        self::assertFalse($this->throttle->hit(ThrottleScope::Stamp, 'a', 1, 0, new \DateTimeImmutable('2026-06-01 10:00:00')));
        self::assertTrue($this->throttle->hit(ThrottleScope::Stamp, 'a', 1, 0, new \DateTimeImmutable('2026-06-01 10:00:01')));
    }

    public function testThePurgeCountsOnADryRunAndDropsOtherwise(): void
    {
        $this->throttle->hit(ThrottleScope::Sender, 'a', 1, 60, new \DateTimeImmutable('2026-06-01 10:00:00'));
        $this->throttle->hit(ThrottleScope::Sender, 'b', 1, 3600, new \DateTimeImmutable('2026-06-01 10:00:00'));
        $later = new \DateTimeImmutable('2026-06-01 10:05:00');

        self::assertSame(1, $this->throttle->purge($later, true));
        self::assertSame(2, $this->counters->counters());
        self::assertSame(1, $this->throttle->purge($later));
        self::assertSame(1, $this->counters->counters());
    }
}

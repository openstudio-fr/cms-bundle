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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Form\Storage\ThrottleCounter;
use OpenStudio\CmsBundle\Form\ThrottleScope;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The counters of the rate limit in memory, for the unit tests of the code that uses them: it holds to
 * ThrottleCounterContract as the adapters do. One process, so no race to hold.
 */
final class InMemoryThrottleCounter implements ThrottleCounter
{
    /** @var array<string, array{hits: int, expires: string}> */
    private array $counters = [];

    public function hit(ThrottleScope $scope, string $subject, \DateTimeImmutable $now, int $windowSeconds): int
    {
        $key = $scope->value.'|'.$subject;
        $at = StoredTime::of($now);

        if (isset($this->counters[$key]) && $this->counters[$key]['expires'] > $at) {
            return ++$this->counters[$key]['hits'];
        }

        $this->counters[$key] = ['hits' => 1, 'expires' => StoredTime::of($now->modify(\sprintf('+%d seconds', $windowSeconds)))];

        return 1;
    }

    public function countClosed(\DateTimeImmutable $now): int
    {
        $at = StoredTime::of($now);

        return \count(array_filter($this->counters, static fn (array $counter): bool => $counter['expires'] <= $at));
    }

    public function removeClosed(\DateTimeImmutable $now): int
    {
        $at = StoredTime::of($now);
        $removed = 0;

        foreach ($this->counters as $key => $counter) {
            if ($counter['expires'] <= $at) {
                unset($this->counters[$key]);
                ++$removed;
            }
        }

        return $removed;
    }

    /**
     * @return array{int, string}|null the hits and the closing of the window, as stored
     */
    public function stored(ThrottleScope $scope, string $subject): ?array
    {
        $counter = $this->counters[$scope->value.'|'.$subject] ?? null;

        return null === $counter ? null : [$counter['hits'], $counter['expires']];
    }

    public function counters(): int
    {
        return \count($this->counters);
    }
}

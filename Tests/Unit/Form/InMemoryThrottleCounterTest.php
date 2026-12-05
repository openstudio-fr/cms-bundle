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

use OpenStudio\CmsBundle\Form\Storage\ThrottleCounter;
use OpenStudio\CmsBundle\Form\ThrottleScope;
use OpenStudio\CmsBundle\Tests\Contract\Form\ThrottleCounterContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryThrottleCounter;
use PHPUnit\Framework\TestCase;

final class InMemoryThrottleCounterTest extends TestCase
{
    use ThrottleCounterContract;

    private InMemoryThrottleCounter $counter;

    protected function setUp(): void
    {
        $this->counter = new InMemoryThrottleCounter();
    }

    protected function counter(): ThrottleCounter
    {
        return $this->counter;
    }

    protected function storedCounter(ThrottleScope $scope, string $subject): ?array
    {
        return $this->counter->stored($scope, $subject);
    }

    protected function storedCounters(): int
    {
        return $this->counter->counters();
    }
}

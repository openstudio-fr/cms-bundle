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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\CallCosts;
use OpenStudio\CmsBundle\Tests\Contract\Generation\CallCostsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryCallCosts;
use PHPUnit\Framework\TestCase;

/**
 * The double the unit tests of the core read the cost of a call from holds to the contract, as the adapter does.
 */
final class InMemoryCallCostsTest extends TestCase
{
    use CallCostsContract;

    private InMemoryCallCosts $costs;

    private int $next = 1;

    protected function setUp(): void
    {
        $this->costs = new InMemoryCallCosts();
    }

    protected function callCosts(): CallCosts
    {
        return $this->costs;
    }

    protected function hostLogged(string $cost): int
    {
        $this->costs->record($this->next, $cost);

        return $this->next++;
    }

    protected function missingLogId(): int
    {
        return 999999;
    }

    public function testALineKeptWithNoCostIsAnUnknownCost(): void
    {
        $this->costs->record(5, null);

        self::assertNull($this->costs->of(5));
    }
}

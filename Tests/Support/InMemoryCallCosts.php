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

use OpenStudio\CmsBundle\Generation\Ai\Gateway\CallCosts;

/**
 * The costs of calls as the tests of the core read them, with no usage log behind.
 */
final class InMemoryCallCosts implements CallCosts
{
    /** @var array<int, string|null> */
    private array $costs = [];

    /**
     * A line of the log: its cost, or null when the host keeps the line without knowing the cost.
     */
    public function record(int $logId, ?string $cost): self
    {
        $this->costs[$logId] = $cost;

        return $this;
    }

    public function of(int $logId): ?string
    {
        return $this->costs[$logId] ?? null;
    }

    public function known(): bool
    {
        return true;
    }
}

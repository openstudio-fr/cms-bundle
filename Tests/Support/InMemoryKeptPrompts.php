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

use OpenStudio\CmsBundle\Generation\Ai\Gateway\KeptPrompts;

/**
 * The prompts a usage log keeps, as the unit tests of the core read them, with no log behind.
 */
final class InMemoryKeptPrompts implements KeptPrompts
{
    /** @var array<int, string|null> */
    private array $prompts = [];

    private int $next = 1;

    public function __construct(
        private readonly int $retentionDays = 30,
    ) {
    }

    /**
     * A line of the log, keeping this prompt or none: its id.
     */
    public function log(?string $prompt): int
    {
        $id = $this->next++;
        $this->prompts[$id] = $prompt;

        return $id;
    }

    public function keptAmong(array $logIds): array
    {
        $kept = [];

        foreach (array_unique($logIds) as $id) {
            if (null !== ($this->prompts[$id] ?? null)) {
                $kept[] = $id;
            }
        }

        return $kept;
    }

    public function retentionDays(): int
    {
        return $this->retentionDays;
    }

    public function logName(): string
    {
        return 'the AI log of the core';
    }
}

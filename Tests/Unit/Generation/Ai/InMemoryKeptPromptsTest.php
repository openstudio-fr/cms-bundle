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

use OpenStudio\CmsBundle\Generation\Ai\Gateway\KeptPrompts;
use OpenStudio\CmsBundle\Tests\Contract\Generation\KeptPromptsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryKeptPrompts;
use PHPUnit\Framework\TestCase;

/**
 * The double the unit tests of the core read the prompts of the usage log from holds to the contract, as the adapters do.
 */
final class InMemoryKeptPromptsTest extends TestCase
{
    use KeptPromptsContract;

    private InMemoryKeptPrompts $prompts;

    protected function setUp(): void
    {
        $this->prompts = new InMemoryKeptPrompts(12);
    }

    protected function keptPrompts(): KeptPrompts
    {
        return $this->prompts;
    }

    protected function hostLogged(?string $prompt): int
    {
        return $this->prompts->log($prompt);
    }

    protected function missingLogId(): int
    {
        return 1000000;
    }

    protected function hostRetentionDays(): int
    {
        return 12;
    }
}

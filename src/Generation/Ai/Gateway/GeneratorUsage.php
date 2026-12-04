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

namespace OpenStudio\CmsBundle\Generation\Ai\Gateway;

/**
 * One usage of the AI the product declares: what a host registers with its AI layer, and what a test holds the
 * declaration of the host equal to.
 */
final readonly class GeneratorUsage
{
    /**
     * @param list<UsageCapability> $capabilities
     * @param bool                  $generative   whether what it writes carries the mark of a generated content
     * @param array<string, string> $guardrails   guardrail name to mode
     */
    public function __construct(
        public string $id,
        public string $purpose,
        public UsageAudience $audience,
        public UsageTier $tier,
        public array $capabilities,
        public bool $generative,
        public array $guardrails = [],
    ) {
    }
}

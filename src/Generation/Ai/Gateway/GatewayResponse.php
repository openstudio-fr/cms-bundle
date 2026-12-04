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
 * What the model answered.
 */
final readonly class GatewayResponse
{
    /**
     * @param string|null    $cost      a decimal string; null when the cost is unknown
     * @param list<ToolCall> $toolCalls
     * @param object|null    $hostState what the adapter needs to send this response back in a conversation; opaque, the core never reads it
     */
    public function __construct(
        public string $text,
        public string $model,
        public FinishReason $finish,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $cacheReadTokens = 0,
        public int $cacheWriteTokens = 0,
        public ?string $cost = null,
        public ?int $logId = null,
        public ?Provenance $provenance = null,
        public array $toolCalls = [],
        public ?object $hostState = null,
    ) {
    }

    public function hasToolCalls(): bool
    {
        return [] !== $this->toolCalls;
    }
}

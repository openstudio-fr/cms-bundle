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

namespace OpenStudio\CmsBundle\Tests\Support\Gateway;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\FinishReason;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\ToolCall;

/**
 * What the host of a gateway answers, as the contract writes it: neutral, in no type of a host.
 */
final readonly class HostAnswer
{
    /**
     * @param list<ToolCall>            $toolCalls
     * @param array<string, mixed>|null $provenance the stored shape of the mark, as the host gives it
     */
    public function __construct(
        public string $text = '',
        public FinishReason $finish = FinishReason::Completed,
        public int $inputTokens = 10,
        public int $outputTokens = 5,
        public int $cacheReadTokens = 0,
        public int $cacheWriteTokens = 0,
        public ?string $cost = '0.00100000',
        public ?int $logId = 1,
        public array $toolCalls = [],
        public ?array $provenance = null,
        public string $model = 'fake-model',
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public static function mark(string $usage = 'theliacms.page_generation', string $model = 'fake-model', int $logId = 1): array
    {
        return ['ai_generated' => true, 'usage' => $usage, 'model' => $model, 'generated_at' => '2026-10-28T10:00:00+00:00', 'log_id' => $logId];
    }
}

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

namespace OpenStudio\CmsBundle\Symfony\Generation;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\KeptPrompts;

/**
 * The prompts the usage log of the bundle still keeps (`cms_ai_usage_log`, emptied by AiPromptPurge after the days the
 * application keeps them), and those days.
 */
final readonly class LoggedPrompts implements KeptPrompts
{
    public function __construct(
        private DbalAiUsageLog $log,
        private int $retentionDays,
    ) {
    }

    public function keptAmong(array $logIds): array
    {
        return $this->log->keepingPrompts($logIds);
    }

    public function retentionDays(): int
    {
        return $this->retentionDays;
    }

    public function logName(): string
    {
        return 'the AI usage log of the bundle';
    }
}

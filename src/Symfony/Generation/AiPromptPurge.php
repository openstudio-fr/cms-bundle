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

use OpenStudio\CmsBundle\Maintenance\MaintenancePurge;
use OpenStudio\CmsBundle\Maintenance\PurgeReport;
use Symfony\Component\Clock\Clock;

/**
 * Empties the prompts of the usage log once they are older than the days the application keeps them
 * (`prompt_retention_days` of `openstudio_cms.ai`, 30 by default). The line stays, with its tokens: only the text sent
 * to the provider goes. Run by `openstudio_cms:maintenance:purge`.
 */
final readonly class AiPromptPurge implements MaintenancePurge
{
    public function __construct(
        private DbalAiUsageLog $log,
        private int $retentionDays,
    ) {
    }

    public function purgeDue(bool $dryRun): PurgeReport
    {
        $limit = Clock::get()->now()->modify(\sprintf('-%d days', $this->retentionDays));
        $count = $dryRun ? $this->log->countPromptsBefore($limit) : $this->log->emptyPromptsBefore($limit);

        return new PurgeReport('AI prompts of the usage log', $count, $dryRun, 'emptied', 'to empty');
    }
}

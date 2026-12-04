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

namespace OpenStudio\CmsBundle\Generation;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\KeptPrompts;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Maintenance\MaintenancePurge;
use OpenStudio\CmsBundle\Maintenance\PurgeReport;

/**
 * Empties the prompts the ledger keeps once the host no longer keeps its own.
 *
 * A row of the ledger holds the prompt of its call (the brief and what it
 * read of the site) so an editor can iterate from it. The host already decides
 * how long a prompt lives: it empties the prompt of its usage log at the end
 * of that time (Thelia, per usage, and never stores it when the shop asked for
 * none; the Symfony adapter after the days the application keeps them). The
 * ledger follows the host instead of adding a second duration: a prompt goes
 * when the line of the usage log it points at holds none or is gone
 * (KeptPrompts). A row without such a pointer (written before 2.4.0, or a call
 * refused before it reached the host) goes after the retention of the host.
 *
 * Only the prompt goes: the brief the editor wrote, the document and the cost
 * stay, they are the history of the page and the spend of the site.
 */
final readonly class PromptPurger implements MaintenancePurge
{
    public function __construct(
        private GenerationLedger $ledger,
        private KeptPrompts $prompts,
    ) {
    }

    /**
     * @return int the prompts emptied, or that would be when $dryRun
     */
    public function purge(bool $dryRun, ?\DateTimeImmutable $now = null): int
    {
        $now ??= new \DateTimeImmutable();
        $rows = $this->ledger->keptPrompts($now->modify(\sprintf('-%d days', $this->prompts->retentionDays())));
        $kept = array_flip($this->prompts->keptAmong(array_values(array_unique(array_filter($rows, static fn (?int $logId): bool => null !== $logId)))));
        $due = [];

        foreach ($rows as $id => $logId) {
            if (null === $logId || !isset($kept[$logId])) {
                $due[] = $id;
            }
        }

        return $dryRun ? \count($due) : $this->ledger->emptyPrompts($due);
    }

    public function purgeDue(bool $dryRun): PurgeReport
    {
        return new PurgeReport(\sprintf('CMS generator prompts (as %s)', $this->prompts->logName()), $this->purge($dryRun), $dryRun, 'emptied', 'to empty');
    }
}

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

namespace OpenStudio\CmsBundle\Tests\Contract\Admin;

use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Generation\Component\ComponentCandidates;
use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;

/**
 * A candidate component, as the generator leaves it in the ledger: the contracts of the screens that read one write the
 * row themselves, since the generator is the adapter's until step 7.
 */
trait GivesComponentCandidates
{
    abstract protected function generationLedger(): GenerationLedger;

    /**
     * @param int $componentId the row of the kept component it changes, 0 for a new one
     *
     * @return int the row of the ledger, the id of the candidate
     */
    protected function givenACandidate(SiteComponent $component, int $componentId = 0, ?string $basedOn = null, string $status = GenerationHistory::STATUS_DONE): int
    {
        return $this->generationLedger()->add(new LedgerValues(
            targetType: GenerationTarget::TYPE_COMPONENT,
            targetId: $componentId,
            locale: 'fr_FR',
            kind: 'generate',
            status: $status,
            prompt: 'A table of prices.',
            turns: 1,
            costUsd: '0.0100',
            document: ComponentCandidates::documentOf($component, null, $basedOn, null === $basedOn ? '' : 'A variant.'),
        ));
    }

    /**
     * A call that wrote no component because the site already has what was asked: the row names the component.
     *
     * @return int the row of the ledger, the id of the candidate
     */
    protected function givenACandidateThatIsAlreadyThere(string $existing, string $reason = 'It already shows plans.'): int
    {
        return $this->generationLedger()->add(new LedgerValues(
            targetType: GenerationTarget::TYPE_COMPONENT,
            targetId: 0,
            locale: 'fr_FR',
            kind: 'generate',
            status: GenerationHistory::STATUS_DONE,
            prompt: 'A table of prices.',
            turns: 1,
            costUsd: '0.0100',
            document: ComponentCandidates::documentOf(null, $existing, null, $reason),
        ));
    }
}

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

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\Generation\Guardrail\ReferenceFileJudging;
use OpenStudio\CmsBundle\Symfony\Ai\AiConfiguration;

/**
 * The judge of joined files on a Symfony host, as `openstudio_cms.ai.reference_file_judge` sets it: `block` (the
 * default) runs it on every usage that declares it, `off` leaves it out of all of them.
 */
final readonly class ConfiguredReferenceFileJudging implements ReferenceFileJudging
{
    public function __construct(private string $mode = AiConfiguration::REFERENCE_FILE_JUDGE_BLOCK)
    {
    }

    public function leavesTheJudgeOut(string $usage = GeneratorUsages::PAGE_GENERATION): bool
    {
        return AiConfiguration::REFERENCE_FILE_JUDGE_OFF === $this->mode;
    }
}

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

namespace OpenStudio\CmsBundle\Generation\Guardrail;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;

/**
 * Whether the settings of the host leave the judge of joined files out of a usage that declares it (the pages and the
 * components, in `block` mode, in the catalogue of the usages). Thelia: the merchant's choice of the guardrails of
 * the usage in the AI settings; Symfony: `openstudio_cms.ai.reference_file_judge`.
 */
interface ReferenceFileJudging
{
    public function leavesTheJudgeOut(string $usage = GeneratorUsages::PAGE_GENERATION): bool;
}

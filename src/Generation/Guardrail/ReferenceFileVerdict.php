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
 * What the judge of a file joined to a request says of it. Only the first case lets the call go on; the value of each
 * other case is the reason a host writes in its log (`reference_rejected`, `unavailable`, `jurisdiction`, `truncated`).
 */
enum ReferenceFileVerdict: string
{
    /** Every file of the request reads as material to write from, or there is nothing to judge. */
    case Material = 'material';

    /** A file reads as instructions rather than as a document. */
    case Instructions = GeneratorUsages::REFERENCE_FILE_REJECTED;

    /** The judge could not run, or answered something else than its word. */
    case Unavailable = 'unavailable';

    /** The judge would run on a model outside the jurisdiction the site allows. */
    case Jurisdiction = 'jurisdiction';

    /** The output limit of the judge was spent before its word came out. */
    case Truncated = 'truncated';

    public function passes(): bool
    {
        return self::Material === $this;
    }
}

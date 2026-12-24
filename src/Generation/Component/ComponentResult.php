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

namespace OpenStudio\CmsBundle\Generation\Component;

use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Provenance;
use OpenStudio\CmsBundle\Generation\Usage;

/**
 * What the model answered to a request for a component, with what the call
 * cost: a component the site checked (`component`, also after a `copy`, which
 * then names its source in `basedOn`), or the name of a component the site
 * already has (`existing`), in which case there is no component. Nothing is
 * kept yet: the editor looks at it first.
 */
final readonly class ComponentResult
{
    // The outcomes the ledger keeps, read back by the core.
    public const string COMPONENT = ComponentCandidate::COMPONENT;

    public const string EXISTING = ComponentCandidate::EXISTING;

    public const string COPY = 'copy';

    /** A change that what the theme draws does not allow: the answer says why, and nothing is made. */
    public const string IMPOSSIBLE = 'impossible';

    /** What the answer may say; `copy` leads to a second answer, which is a component. */
    public const array OUTCOMES_ASKED = [self::COMPONENT, self::EXISTING, self::COPY];

    /**
     * @param string|null $existing the name of the component that already does what is asked, when the outcome is `existing`
     * @param string|null $basedOn  the `Site:` name of the component copied, after a copy
     */
    public function __construct(
        public ?SiteComponent $component,
        public string $model,
        public ?string $requestId,
        public Usage $usage,
        public float $costUsd,
        public int $durationMs,
        public int $turns,
        public int $logId,
        public ?Provenance $provenance = null,
        public string $outcome = self::COMPONENT,
        public ?string $existing = null,
        public ?string $basedOn = null,
        public string $reason = '',
    ) {
    }
}

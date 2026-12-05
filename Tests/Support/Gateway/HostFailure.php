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

use OpenStudio\CmsBundle\Generation\Ai\Gateway\RefusalKind;

/**
 * What the host of a gateway refuses or fails with, as the contract writes it. The text of the provider is
 * there to be found nowhere in what the port raises.
 */
final readonly class HostFailure
{
    public const string PROVIDER_TEXT = 'secret-provider-text overloaded_error';

    public function __construct(
        public RefusalKind $kind,
        public ?int $logId = null,
        public bool $retryable = false,
        public ?string $guardrail = null,
        public ?string $reason = null,
    ) {
    }
}

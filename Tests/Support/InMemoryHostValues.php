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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Settings\SenderRateLimit;

/**
 * The values of a host held in memory, for the unit tests of the code that
 * reads them.
 */
final readonly class InMemoryHostValues implements HostValues
{
    public function __construct(
        private string $siteName = '',
        private string $siteDescription = '',
        private string $senderAddress = '',
        private string $siteUrl = '',
        private SenderRateLimit $senderRateLimit = new SenderRateLimit(),
    ) {
    }

    public function siteName(): string
    {
        return $this->siteName;
    }

    public function siteDescription(): string
    {
        return $this->siteDescription;
    }

    public function senderAddress(): string
    {
        return $this->senderAddress;
    }

    public function siteUrl(): string
    {
        return $this->siteUrl;
    }

    public function senderRateLimit(): SenderRateLimit
    {
        return $this->senderRateLimit;
    }
}

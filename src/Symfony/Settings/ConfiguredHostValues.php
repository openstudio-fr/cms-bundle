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

namespace OpenStudio\CmsBundle\Symfony\Settings;

use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Settings\SenderRateLimit;

/**
 * The values of the site, as the application configures them.
 */
final readonly class ConfiguredHostValues implements HostValues
{
    public function __construct(
        private SiteConfiguration $configuration,
    ) {
    }

    public function siteName(): string
    {
        return $this->configuration->siteName;
    }

    public function siteDescription(): string
    {
        return $this->configuration->siteDescription;
    }

    public function senderAddress(): string
    {
        return $this->configuration->senderAddress;
    }

    public function siteUrl(): string
    {
        return $this->configuration->siteUrl;
    }

    public function senderRateLimit(): SenderRateLimit
    {
        return $this->configuration->senderRateLimit();
    }
}

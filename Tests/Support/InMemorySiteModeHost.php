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

use OpenStudio\CmsBundle\Settings\Admin\SiteModeHost;
use OpenStudio\CmsBundle\Settings\SiteMode;

/**
 * The site mode of a host as a test sets it: offered or not, a profile that exists or not, and the modes that
 * followed, in order.
 */
final class InMemorySiteModeHost implements SiteModeHost
{
    /** @var list<SiteMode> */
    public array $followed = [];

    public function __construct(
        private readonly bool $offers = true,
        public bool $profileExists = false,
        private readonly ?string $notice = null,
    ) {
    }

    public function offersSiteMode(): bool
    {
        return $this->offers;
    }

    public function editorProfileExists(): bool
    {
        return $this->profileExists;
    }

    public function followed(SiteMode $mode): ?string
    {
        $this->followed[] = $mode;

        return $this->notice;
    }
}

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

use OpenStudio\CmsBundle\Settings\Admin\SiteModeHost;
use OpenStudio\CmsBundle\Settings\SiteMode;

/**
 * A Symfony host has no shop: no mode to choose (a site nobody told is a showcase), nothing that follows a mode, no
 * profile of editors.
 */
final readonly class NoSiteModeHost implements SiteModeHost
{
    public function offersSiteMode(): bool
    {
        return false;
    }

    public function editorProfileExists(): bool
    {
        return false;
    }

    public function followed(SiteMode $mode): ?string
    {
        return null;
    }
}

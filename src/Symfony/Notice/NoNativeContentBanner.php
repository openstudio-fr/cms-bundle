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

namespace OpenStudio\CmsBundle\Symfony\Notice;

use OpenStudio\CmsBundle\Notice\NativeContentBanner;

/**
 * A Symfony host has no native contents to announce: the Pages screen prints no banner.
 */
final readonly class NoNativeContentBanner implements NativeContentBanner
{
    public function bannerCount(): ?int
    {
        return null;
    }
}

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

use OpenStudio\CmsBundle\Settings\SiteFonts;

/**
 * Removes the fonts a test sent, and their directory once it is empty: it may stand under the one of the media library,
 * where other tests expect files only.
 */
final class FontsOfATest
{
    public static function remove(SiteFonts $fonts, string ...$files): void
    {
        foreach ($files as $file) {
            $path = $fonts->path($file);

            if (null === $path) {
                continue;
            }

            $fonts->delete($file);

            if (['.', '..'] === scandir(\dirname($path))) {
                rmdir(\dirname($path));
            }
        }
    }
}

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

namespace TheliaCMS\Media\Library;

use OpenStudio\CmsBundle\Media\Library\MediaLibrary;

/**
 * The media library for the code that cannot be handed one: the sections draw
 * their images from static methods. The container gives the library to it at
 * every boot of the kernel (`SiteMediaLibraryBoot`), as a closure so that
 * nothing is built before an image is asked for.
 */
final class SiteMediaLibrary
{
    private static ?\Closure $source = null;

    private static ?MediaLibrary $library = null;

    public static function from(\Closure $source): void
    {
        self::$source = $source;
        self::$library = null;
    }

    public static function get(): MediaLibrary
    {
        if (null === self::$library) {
            self::$library = (self::$source ?? throw new \LogicException('The media library is not available before the kernel has booted.'))();
        }

        return self::$library;
    }
}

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

namespace OpenStudio\CmsBundle\Http\Admin;

/**
 * Where the files of the screens are in the module, the same for every host.
 */
final class AdminAssetSource
{
    /** The folder the paths of `AdminAssets` start from. */
    public static function directory(): string
    {
        return \dirname(__DIR__, 3).'/templates/backOffice/default-twig';
    }

    /** The version of a file: its date, hashed; a file that is not there has no date to hash. */
    public static function versionOf(string $path): string
    {
        return substr(hash('xxh3', (string) @filemtime(self::directory().'/'.$path)), 0, 12);
    }
}

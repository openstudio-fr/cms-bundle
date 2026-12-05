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

use OpenStudio\CmsBundle\OpenStudioCmsBundle;

/**
 * Where a file of the bundle (`templates/`, `translations/`, `skills/`, `assets/`, `docs/`) is, for a test that sits
 * in the Thelia module: the folder of the installed bundle, found by the file of its class, never by a path relative
 * to the test.
 */
final class BundleFiles
{
    public static function root(): string
    {
        return \dirname((new \ReflectionClass(OpenStudioCmsBundle::class))->getFileName(), 2);
    }

    public static function path(string $relative): string
    {
        return self::root().'/'.ltrim($relative, '/');
    }
}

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

use OpenStudio\CmsBundle\Http\Admin\AdminAssets;

/**
 * Assets that exist where the test says: an address under `/assets/`, a version made of the path.
 */
final class InMemoryAdminAssets implements AdminAssets
{
    public function url(string $path): string
    {
        return '/assets/'.$path;
    }

    public function version(string $path): string
    {
        return substr(hash('xxh3', $path), 0, 12);
    }
}

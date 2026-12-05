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

namespace OpenStudio\CmsBundle\Tests\Unit\Http;

use OpenStudio\CmsBundle\Http\Admin\AdminAssets;
use OpenStudio\CmsBundle\Tests\Contract\Http\AdminAssetsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryAdminAssets;
use PHPUnit\Framework\TestCase;

final class InMemoryAdminAssetsTest extends TestCase
{
    use AdminAssetsContract;

    protected function adminAssets(): AdminAssets
    {
        return new InMemoryAdminAssets();
    }
}

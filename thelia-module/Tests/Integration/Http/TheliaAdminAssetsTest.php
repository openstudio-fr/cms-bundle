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

namespace TheliaCMS\Tests\Integration\Http;

use OpenStudio\CmsBundle\Http\Admin\AdminAssets;
use TheliaCMS\Http\Admin\TheliaAdminAssets;
use TheliaCMS\Tests\Contract\Http\AdminAssetsContract;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaCMS\Tests\Support\BundleFiles;

/**
 * The assets of the screens on Thelia: `module_asset()` of the core, copied under the public folder of the shop.
 */
final class TheliaAdminAssetsTest extends AdminScreenTestCase
{
    use AdminAssetsContract;

    public function testTheAddressIsThePublicCopyOfTheFile(): void
    {
        $url = $this->adminAssets()->url('assets/linked-pages.js');

        self::assertStringContainsString('/assets/backOffice/default-twig/TheliaCMS/assets/linked-pages.js', $url);
        self::assertFileEquals(
            BundleFiles::path('templates/backOffice/default-twig/assets/linked-pages.js'),
            rtrim(THELIA_WEB_DIR, '/').'/assets/backOffice/default-twig/TheliaCMS/assets/linked-pages.js',
        );
    }

    protected function adminAssets(): AdminAssets
    {
        // The core resolves the address of an asset for the template of the page being drawn: one has to be.
        $this->screen('/admin/cms/tags');

        // The adapter itself: the alias of the port is inlined into the services that ask for it.
        /** @var AdminAssets $assets */
        $assets = $this->getService(TheliaAdminAssets::class);

        return $assets;
    }
}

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

namespace OpenStudio\CmsBundle\Tests\Contract\Http;

use OpenStudio\CmsBundle\Http\Admin\AdminAssets;

/**
 * What every host gives the screens for their scripts and stylesheets: an address that names the file, and a
 * version that follows it. Where the file is served from, and the bytes it answers, are the host's (Thelia copies it
 * under its public folder, a Symfony host serves it by a route of the bundle: each has its own cases).
 */
trait AdminAssetsContract
{
    abstract protected function adminAssets(): AdminAssets;

    public function testTheAddressNamesTheFile(): void
    {
        $url = $this->adminAssets()->url('assets/linked-pages.js');

        self::assertStringContainsString('linked-pages.js', $url);
        self::assertNotSame($url, $this->adminAssets()->url('assets/media-list.js'), 'Two files, two addresses.');
    }

    public function testTheVersionIsTwelveHexadecimalCharactersAndStaysTheSame(): void
    {
        $version = $this->adminAssets()->version('assets/linked-pages.js');

        self::assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $version);
        self::assertSame($version, $this->adminAssets()->version('assets/linked-pages.js'));
    }

    public function testTheVersionDiffersFromFileToFile(): void
    {
        self::assertNotSame($this->adminAssets()->version('assets/linked-pages.js'), $this->adminAssets()->version('assets/missing-asset.js'), 'A file that is not there has no date to hash.');
    }
}

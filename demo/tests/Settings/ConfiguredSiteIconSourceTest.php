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

namespace App\Tests\Settings;

use OpenStudio\CmsBundle\Settings\SiteIcon;
use OpenStudio\CmsBundle\Symfony\Settings\ConfiguredSiteIconSource;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use OpenStudio\CmsBundle\Tests\Contract\Settings\SiteIconContract;

/**
 * The icon of the site on a Symfony application: the file its parameter names.
 */
final class ConfiguredSiteIconSourceTest extends KernelTestCase
{
    use SiteIconContract;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/cms-site-icon-'.bin2hex(random_bytes(6));
        mkdir($this->directory, 0o700, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
        parent::tearDown();
    }

    public function testTheContainerGivesNoIconWhenTheParameterIsNotSet(): void
    {
        $icon = self::getContainer()->get('test.'.SiteIcon::class);
        self::assertInstanceOf(SiteIcon::class, $icon);

        self::assertNull($icon->path());
    }

    protected function iconDirectory(): string
    {
        return $this->directory;
    }

    protected function iconWith(?string $name): SiteIcon
    {
        // The host names a file by its path: what it can say of a name is its last segment, in the folder.
        $parameters = new ParameterBag(null === $name ? [] : [SymfonyServices::SITE_ICON_FILE => $this->directory.'/'.basename($name)]);

        return new SiteIcon(new ConfiguredSiteIconSource($parameters));
    }
}

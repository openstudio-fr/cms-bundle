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

namespace OpenStudio\CmsBundle\Tests\Unit\Settings;

use OpenStudio\CmsBundle\Settings\SiteIcon;
use OpenStudio\CmsBundle\Tests\Contract\Settings\SiteIconContract;
use OpenStudio\CmsBundle\Tests\Support\InMemorySiteIconSource;
use PHPUnit\Framework\TestCase;

/**
 * The icon of the site over the double of its source.
 */
final class SiteIconSourceTest extends TestCase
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
    }

    protected function iconDirectory(): string
    {
        return $this->directory;
    }

    protected function iconWith(?string $name): SiteIcon
    {
        return new SiteIcon(new InMemorySiteIconSource($name, $this->directory));
    }
}

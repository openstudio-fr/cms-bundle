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

namespace App\Tests\Component;

use OpenStudio\CmsBundle\Component\Admin\ToolkitAddresses;
use OpenStudio\CmsBundle\Symfony\Component\ShowcaseToolkitAddresses;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Component\ToolkitAddressesContract;

/**
 * The address of the toolkit on a Symfony application whose kernel has not registered the component showcase (the package
 * is installed, as the demonstration has it, the bundle is not): the host has no toolkit, so the screens of the components
 * draw no link to one. The showcase registered is `ShowcaseLibraryTest`.
 */
final class ToolkitAddressesTest extends KernelTestCase
{
    use ToolkitAddressesContract;

    protected function setUp(): void
    {
        // A kernel of its own: the cache of the variant carries `|no-showcase` (`Kernel::getCacheDir()`).
        self::ensureKernelShutdown();
        $_SERVER['DEMO_NO_SHOWCASE'] = $_ENV['DEMO_NO_SHOWCASE'] = '1';
        putenv('DEMO_NO_SHOWCASE=1');
    }

    protected function tearDown(): void
    {
        unset($_SERVER['DEMO_NO_SHOWCASE'], $_ENV['DEMO_NO_SHOWCASE']);
        putenv('DEMO_NO_SHOWCASE');
        self::ensureKernelShutdown();

        parent::tearDown();
    }

    protected function toolkit(): ToolkitAddresses
    {
        $toolkit = self::getContainer()->get('test.'.ToolkitAddresses::class);
        self::assertInstanceOf(ShowcaseToolkitAddresses::class, $toolkit, 'The showcase is installed, so its adapter stands; it answers nothing without the bundle.');

        return $toolkit;
    }

    protected function expectedUrl(): ?string
    {
        return null;
    }
}

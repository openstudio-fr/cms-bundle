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

namespace App\Tests\Media;

use OpenStudio\CmsBundle\Content\ImageSource;
use OpenStudio\CmsBundle\Media\Library\MediaAddresses;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\SiteMediaLibrary;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaLibrary;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A process that has no request and no command, a Messenger worker for one, draws an image: the bundle fills the bridge of the
 * sections when the kernel boots (`OpenStudioCmsBundle::boot()`), where the listeners of the request and of the console, which
 * `SiteMediaLibraryFillTest` covers, never run.
 */
final class BundleBootFillsTheLibraryTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->empty();
    }

    protected function tearDown(): void
    {
        $this->empty();
        parent::tearDown();
    }

    public function testAnImageIsDrawnByAKernelThatBootedAndServedNothing(): void
    {
        self::bootKernel();
        $id = self::getContainer()->get('test.'.MediaLibrary::class)->store(MediaFiles::raster('png'), 'Hero', 'en_US')->id;

        // What a worker has: a new process, the bridge as nothing has filled it, then the boot of the kernel.
        self::ensureKernelShutdown();
        $this->empty();
        self::bootKernel();

        self::assertSame(MediaAddresses::image($id, 'png', 'full'), ImageSource::of($id));
    }

    public function testTheBridgeHoldsTheLibraryOfTheContainerOnceTheKernelBooted(): void
    {
        self::bootKernel();

        $library = SiteMediaLibrary::get();
        self::assertInstanceOf(DbalMediaLibrary::class, $library);
        self::assertSame(self::getContainer()->get('test.'.MediaLibrary::class), $library);
    }

    /** The bridge holds a source that fails, so that only the boot of the kernel can have filled it (the pitfall of a bridge filled by an earlier test). */
    private function empty(): void
    {
        SiteMediaLibrary::from(static fn (): MediaLibrary => throw new \LogicException('The kernel did not fill the bridge.'));
    }
}

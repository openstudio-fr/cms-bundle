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
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The static bridge the sections draw their images through is filled by the
 * kernel itself: at the first request and at the first command, with no
 * `from()` of the test between the boot and the drawing.
 */
final class SiteMediaLibraryFillTest extends WebTestCase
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

    public function testARequestFillsTheBridgeWithTheLibraryOfTheContainer(): void
    {
        $client = static::createClient();
        $this->empty();

        $client->request('GET', '/login');

        $library = SiteMediaLibrary::get();
        self::assertInstanceOf(DbalMediaLibrary::class, $library);
        self::assertSame($client->getContainer()->get('test.'.MediaLibrary::class), $library);
    }

    public function testTheBridgeIsFilledBeforeAnythingThatListensToTheRequestAfterIt(): void
    {
        $client = static::createClient();
        $this->empty();
        $filled = null;
        // A listener of the application that draws something at the start of a request (the closed site draws a page at 40).
        $client->getContainer()->get('event_dispatcher')->addListener(KernelEvents::REQUEST, static function () use (&$filled): void {
            try {
                SiteMediaLibrary::get();
                $filled = true;
            } catch (\LogicException) {
                $filled = false;
            }
        }, 100);

        $client->request('GET', '/login');

        self::assertTrue($filled, 'The bridge was filled when the request reached the listeners that draw.');
    }

    public function testTheBridgeIsFilledBeforeTheCommandRuns(): void
    {
        self::bootKernel();
        $this->empty();
        $filled = null;
        self::getContainer()->get('event_dispatcher')->addListener(ConsoleEvents::COMMAND, static function () use (&$filled): void {
            try {
                SiteMediaLibrary::get();
                $filled = true;
            } catch (\LogicException) {
                $filled = false;
            }
        }, 100);
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);

        (new ApplicationTester($application))->run(['command' => 'about']);

        self::assertTrue($filled);
    }

    public function testAnImageIsDrawnThroughTheBridgeOnceARequestWentThrough(): void
    {
        $client = static::createClient();
        $id = $client->getContainer()->get('test.'.MediaLibrary::class)->store(MediaFiles::raster('png'), 'Hero', 'en_US')->id;
        $this->empty();

        $client->request('GET', '/login');

        self::assertSame(MediaAddresses::image($id, 'png', 'full'), ImageSource::of($id));
    }

    public function testACommandFillsTheBridgeWithoutAnyRequest(): void
    {
        self::bootKernel();
        $this->empty();
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);

        (new ApplicationTester($application))->run(['command' => 'about']);

        self::assertInstanceOf(DbalMediaLibrary::class, SiteMediaLibrary::get());
    }

    /** The bridge holds a source that fails, so that only the kernel can have filled it. */
    private function empty(): void
    {
        SiteMediaLibrary::from(static fn (): MediaLibrary => throw new \LogicException('The kernel did not fill the bridge.'));
    }
}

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

namespace App\Tests\Bundle;

use App\Tests\Support\InertBundleKernel;
use OpenStudio\CmsBundle\Page\PageResponder;
use OpenStudio\CmsBundle\Symfony\Media\SiteMediaLibraryFill;
use OpenStudio\CmsBundle\Symfony\Routing\BundleRoutes;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;

/**
 * Symfony Flex registers the bundle in `config/bundles.php` as soon as it is installed, and Symfony loads the extension of every
 * registered bundle, with an empty configuration when the application wrote no key (as for `openstudio_cms: ~`). Such a host
 * registers nothing and `boot()` does nothing; a key written asks for the two required ones.
 */
final class InertBundleTest extends TestCase
{
    private const array WITNESSES = [BundleRoutes::class, SiteMediaLibraryFill::class, PageResponder::class];

    /**
     * @param array<string, mixed>|null $written
     */
    #[DataProvider('nothingWritten')]
    public function testAKernelThatRegistersTheBundleAndWritesNothingStartsWithNoServiceOfTheCms(?array $written, string $name): void
    {
        $kernel = new InertBundleKernel(self::WITNESSES, $written, $name);
        $kernel->boot();

        try {
            self::assertArrayHasKey('OpenStudioCmsBundle', $kernel->getBundles());

            foreach (self::WITNESSES as $witness) {
                self::assertFalse($kernel->defined[$witness] ?? null, $witness.' is not registered.');
            }

            self::assertFalse($kernel->getContainer()->hasParameter(SymfonyServices::MEDIA_DIRECTORY));
        } finally {
            $kernel->shutdown();
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>|null, string}>
     */
    public static function nothingWritten(): iterable
    {
        yield 'no key' => [null, 'none'];
        yield 'an empty key, openstudio_cms: ~' => [[], 'empty'];
    }

    /**
     * The control of the test above: with the two required keys the witnesses are registered. This host has no Twig, so the
     * container does not compile, after the recorded step (the full host is the demonstration kernel).
     */
    public function testTheBundleWithTheTwoRequiredKeysRegistersTheWitnesses(): void
    {
        $kernel = new InertBundleKernel(self::WITNESSES, ['sign_in_route' => 'app_login', 'media_directory' => '/tmp/openstudio-cms-demo/inert-media'], 'configured');

        try {
            $kernel->boot();
            self::fail('The container of a host with no Twig should not compile.');
        } catch (RuntimeException) {
            foreach (self::WITNESSES as $witness) {
                self::assertTrue($kernel->defined[$witness] ?? null, $witness.' is registered.');
            }
        }
    }

    /**
     * @param array<string, mixed> $written
     */
    #[DataProvider('writtenWithoutTheRequiredKeys')]
    public function testAKeyWrittenWithoutTheTwoRequiredOnesIsRefusedNamingThem(array $written, string $named): void
    {
        $kernel = new InertBundleKernel(self::WITNESSES, $written, 'refused-'.md5($named));

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($named);

        $kernel->boot();
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function writtenWithoutTheRequiredKeys(): iterable
    {
        yield 'a site name only, no sign-in route' => [['site' => ['name' => 'x'], 'media_directory' => '/m'], '"sign_in_route" under "openstudio_cms"'];
        yield 'a site name only, no media directory' => [['site' => ['name' => 'x'], 'sign_in_route' => 'app_login'], '"media_directory" under "openstudio_cms"'];
        yield 'a site name only' => [['site' => ['name' => 'x']], 'under "openstudio_cms" must be configured'];
    }
}

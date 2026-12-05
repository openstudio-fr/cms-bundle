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

namespace OpenStudio\CmsBundle\Tests\Unit\Showcase;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * A host without the component showcase (a suggestion of the bundle, not a requirement): the services of the core load
 * without reading a class that implements one of its interfaces, which would be a fatal error, and the library is not
 * registered. With the showcase it is. Each reading runs in a process of its own, the showcase hidden from the autoloader
 * in the first.
 */
final class WithoutShowcaseTest extends TestCase
{
    public function testTheCoreLoadsWithoutTheShowcaseAndRegistersNoneOfItsLibrary(): void
    {
        $found = $this->read('hide');

        self::assertFalse($found['showcaseInstalled'], 'The showcase is hidden from this process.');
        self::assertSame([], $found['showcaseDefinitions']);
        self::assertSame([], $found['unreadable'], 'Every class the load registered can be read.');
        self::assertGreaterThan(100, $found['definitions']);
    }

    public function testTheCoreRegistersTheLibraryAndItsServicesWhereTheShowcaseIsInstalled(): void
    {
        if (!interface_exists(\OpenStudio\UxShowcaseBundle\Library\ComponentLibraryInterface::class)) {
            self::markTestSkipped('The component showcase is not installed.');
        }

        $found = $this->read('show');

        self::assertTrue($found['showcaseInstalled']);
        self::assertEqualsCanonicalizing([
            'OpenStudio\\CmsBundle\\Showcase\\CmsExampleProvider',
            'OpenStudio\\CmsBundle\\Showcase\\CmsComponentLibrary',
            'OpenStudio\\CmsBundle\\Showcase\\ShowcaseFrameRuntime',
            'OpenStudio\\CmsBundle\\Showcase\\ShowcaseTwigExtension',
        ], $found['showcaseDefinitions'], 'The loader of the core leaves the folder alone: these are the services the guard registers.');
        self::assertSame([], $found['unreadable']);
        self::assertFalse($found['providerAutoconfigured'], 'The host sets autoconfigure by default: a provider tagged by it would feed every library, and list each example twice in this one.');
    }

    /**
     * @return array{showcaseInstalled: bool, definitions: int, showcaseDefinitions: list<string>, providerAutoconfigured: bool|null, unreadable: list<string>}
     */
    private function read(string $mode): array
    {
        $process = new Process([\PHP_BINARY, __DIR__.'/read-core-services.php', (string) \constant('PHPUNIT_COMPOSER_INSTALL'), \dirname(__DIR__, 3), $mode]);
        $process->setTimeout(120);
        $process->run();

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());

        return json_decode($process->getOutput(), true, 512, \JSON_THROW_ON_ERROR);
    }
}

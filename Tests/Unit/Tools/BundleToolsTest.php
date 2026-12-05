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

namespace OpenStudio\CmsBundle\Tests\Unit\Tools;

use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use PHPUnit\Framework\TestCase;

/**
 * The bundle is a library tested on its own tools: its own vendor, its own PHPUnit and PHPStan configurations, and
 * what an archive of it ships.
 */
final class BundleToolsTest extends TestCase
{
    public function testTheUnitTestsRunFromTheVendorOfTheBundleAndPlayItsOwnFolderAlone(): void
    {
        $configuration = $this->read('phpunit.xml.dist');

        self::assertStringContainsString('bootstrap="vendor/autoload.php"', $configuration);
        self::assertSame(1, preg_match_all('#<directory>([^<]+)</directory>#', $configuration, $directories));
        self::assertSame(['Tests/Unit'], $directories[1]);
    }

    public function testTheAnalysisRunsBothRulesOfTheArchitectureOverTheCoreAndTheTests(): void
    {
        $configuration = $this->read('phpstan.dist.neon');

        self::assertStringContainsString('OpenStudio\CmsBundle\Tests\PHPStan\CoreNamesNoHostClassRule', $configuration);
        self::assertStringContainsString('OpenStudio\CmsBundle\Tests\PHPStan\ContentDoesNotDependOnGenerationRule', $configuration);
        self::assertStringContainsString("- src\n        - Tests\n", $configuration);
        self::assertStringContainsString('level: 5', $configuration);
    }

    public function testTheBundleTakesNoLockFileAndNoVendorIntoTheRepository(): void
    {
        $ignored = array_map('trim', explode("\n", $this->read('.gitignore')));

        self::assertContains('/vendor/', $ignored);
        self::assertContains('/composer.lock', $ignored);
    }

    public function testTheArchiveShipsTheContractsAndTheDoublesAndNothingThatTestsOrDevelops(): void
    {
        $rules = array_filter(array_map('trim', explode("\n", $this->read('.gitattributes'))), static fn (string $line): bool => '' !== $line && !str_starts_with($line, '#'));
        $ignored = array_map(static fn (string $line): string => explode(' ', $line)[0], array_filter($rules, static fn (string $line): bool => str_ends_with($line, ' export-ignore')));

        foreach (['/Tests/Unit', '/Tests/PHPStan', '/Tests/Fixtures', '/phpunit.xml.dist', '/phpstan.dist.neon', '/phpstan-baseline.neon', '/thelia-module', '/demo'] as $path) {
            self::assertContains($path, $ignored, $path.' is not shipped.');
        }

        foreach (['/Tests', '/Tests/Contract', '/Tests/Support'] as $path) {
            self::assertNotContains($path, $ignored, $path.' is shipped: the contracts and the doubles are what an adapter plays.');
        }
    }

    private function read(string $relative): string
    {
        return (string) file_get_contents(BundleFiles::path($relative));
    }
}

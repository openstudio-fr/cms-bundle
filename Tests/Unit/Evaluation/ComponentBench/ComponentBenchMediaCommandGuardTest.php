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

namespace OpenStudio\CmsBundle\Tests\Unit\Evaluation\ComponentBench;

use OpenStudio\CmsBundle\Evaluation\ComponentBench\BenchMediaImporter;
use OpenStudio\CmsBundle\Evaluation\ComponentBench\ComponentBenchMediaCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The media of the bench are in the repository, not in the archive Composer installs: run from an installation, the
 * command says so and fails, with no exception.
 */
final class ComponentBenchMediaCommandGuardTest extends TestCase
{
    public function testWithoutTheFolderOfTheBenchItFailsAndSaysTheMediaAreInTheRepository(): void
    {
        // The guard answers before the importer is asked anything.
        $importer = (new \ReflectionClass(BenchMediaImporter::class))->newInstanceWithoutConstructor();
        $tester = new CommandTester(new ComponentBenchMediaCommand($importer, sys_get_temp_dir().'/no-such-bench-media-'.bin2hex(random_bytes(4))));

        $status = $tester->execute([]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('openstudio-fr/cms-bundle', $tester->getDisplay());
        self::assertStringContainsString('not in the installed package', $tester->getDisplay());
        self::assertStringNotContainsString('Exception', $tester->getDisplay());
    }

    public function testInACloneTheDefaultFolderExists(): void
    {
        self::assertDirectoryExists(BenchMediaImporter::defaultDirectory(), 'The tests of the bundle run in a clone, which holds the media of the bench.');
    }
}

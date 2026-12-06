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

namespace App\Tests\Maintenance;

use OpenStudio\CmsBundle\Maintenance\MaintenancePurge;
use OpenStudio\CmsBundle\Maintenance\MaintenancePurges;
use OpenStudio\CmsBundle\Maintenance\PurgeReport;
use OpenStudio\CmsBundle\Symfony\Maintenance\PurgeCommand;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * What runs the purges of the product in a Symfony application: one command,
 * for its scheduler.
 */
final class PurgeCommandTest extends KernelTestCase
{
    public function testTheApplicationOffersTheCommand(): void
    {
        $command = (new Application(self::bootKernel()))->find('openstudio_cms:maintenance:purge');
        $tester = new CommandTester($command);

        self::assertSame(0, $tester->execute([]));
        // The purges of the forms moved to the core with their storage: the answers and the counters.
        self::assertStringContainsString('CMS form submissions past their retention: 0 deleted', $tester->getDisplay());
        self::assertStringContainsString('CMS form counters past their window: 0 deleted', $tester->getDisplay());
        // And the bin of the pages, which a Symfony host had no way to empty.
        self::assertStringContainsString('CMS pages past their time in the bin: 0 deleted', $tester->getDisplay());
    }

    public function testEachPurgeReportsItsLineAndHonoursTheDryRun(): void
    {
        $purge = new class implements MaintenancePurge {
            public ?bool $dryRun = null;

            public function purgeDue(bool $dryRun): PurgeReport
            {
                $this->dryRun = $dryRun;

                return new PurgeReport('CMS pages past their time in the bin', 2, $dryRun);
            }
        };
        $tester = new CommandTester(new PurgeCommand(new MaintenancePurges([$purge])));

        self::assertSame(0, $tester->execute(['--dry-run' => true]));
        self::assertTrue($purge->dryRun);
        self::assertStringContainsString('CMS pages past their time in the bin: 2 to delete', $tester->getDisplay());

        $tester->execute([]);
        self::assertFalse($purge->dryRun);
        self::assertStringContainsString('2 deleted', $tester->getDisplay());
    }
}

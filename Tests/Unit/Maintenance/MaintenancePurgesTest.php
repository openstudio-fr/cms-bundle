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

namespace OpenStudio\CmsBundle\Tests\Unit\Maintenance;

use OpenStudio\CmsBundle\Maintenance\MaintenancePurge;
use OpenStudio\CmsBundle\Maintenance\MaintenancePurges;
use OpenStudio\CmsBundle\Maintenance\PurgeReport;
use PHPUnit\Framework\TestCase;

final class MaintenancePurgesTest extends TestCase
{
    public function testEveryPurgeRunsInTurnWithTheDryRunAsked(): void
    {
        $answers = new RecordingPurge('answers', 3);
        $prompts = new RecordingPurge('prompts', 1);

        $reports = (new MaintenancePurges([$answers, $prompts]))->run(dryRun: true);

        self::assertSame(['answers', 'prompts'], array_map(static fn (PurgeReport $report): string => $report->subject, $reports));
        self::assertSame([true], $answers->asked);
        self::assertSame([true], $prompts->asked);
    }

    public function testALineSaysWhatWentOrWouldGo(): void
    {
        self::assertSame('<comment>CMS pages past their time in the bin:</comment> <info>2 deleted</info>', (new PurgeReport('CMS pages past their time in the bin', 2, false))->line());
        self::assertSame('<comment>Prompts:</comment> <info>4 to empty</info>', (new PurgeReport('Prompts', 4, true, 'emptied', 'to empty'))->line());
    }
}

final class RecordingPurge implements MaintenancePurge
{
    /** @var list<bool> */
    public array $asked = [];

    public function __construct(
        private readonly string $subject,
        private readonly int $due,
    ) {
    }

    public function purgeDue(bool $dryRun): PurgeReport
    {
        $this->asked[] = $dryRun;

        return new PurgeReport($this->subject, $this->due, $dryRun);
    }
}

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
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * `.github/scripts/theliacms-gap.sh` reports the releases of TheliaCMS not merged here: a throwaway repository stands for
 * TheliaCMS (a `main` that will be the mirror after the cutover, and a maintenance branch `2.x`), a clone of it for this
 * repository.
 */
final class TheliaCmsGapScriptTest extends TestCase
{
    private const string OLD_DATE = '2026-01-05T10:00:00+00:00';

    private string $theliaCms;

    private string $here;

    private string $summary;

    private Filesystem $files;

    protected function setUp(): void
    {
        $this->files = new Filesystem();
        $base = sys_get_temp_dir().'/theliacms-gap-'.bin2hex(random_bytes(4));
        $this->theliaCms = $base.'/theliacms';
        $this->here = $base.'/here';
        $this->summary = $base.'/summary.md';

        $this->files->mkdir($this->theliaCms);
        $this->git($this->theliaCms, ['init', '--quiet', '--initial-branch=main']);
        $this->commit($this->theliaCms, 'module.txt', 'the module 2.0.0');
        $this->git($this->theliaCms, ['tag', '2.0.0']);

        $this->git($base, ['clone', '--quiet', $this->theliaCms, $this->here]);
        $this->commit($this->here, 'bundle.txt', 'the work of this repository');

        $this->git($this->theliaCms, ['checkout', '--quiet', '-b', '2.x']);
        $this->commit($this->theliaCms, 'module.txt', 'the module 2.0.1, a fix');
        $this->git($this->theliaCms, ['tag', '2.0.1']);
        $this->git($this->theliaCms, ['checkout', '--quiet', 'main']);
        $this->commit($this->theliaCms, 'mirror.txt', 'the mirror of this repository');
        $this->git($this->theliaCms, ['tag', '3.0.0']);
    }

    protected function tearDown(): void
    {
        if (isset($this->files)) {
            $this->files->remove(\dirname($this->theliaCms));
        }
    }

    public function testAfterTheCutoverATagOfTheMaintenanceBranchIsReportedAndOneOfTheMirrorIsNot(): void
    {
        $gap = $this->gap(['THELIACMS_BRANCHES' => false]);

        self::assertSame(1, $gap->getExitCode(), 'A release of 2.x older than a week fails the job.');
        self::assertStringContainsString('not merged after 7 days: 2.0.1.', $gap->getOutput());
        self::assertStringNotContainsString('3.0.0', $gap->getOutput().$this->summary(), 'A release of the mirror is no release to merge here.');
        self::assertStringContainsString('| `2.x` | 1 | 1 | clean |', $this->summary());
        self::assertMatchesRegularExpression('/Releases not merged: 2\.0\.1 \(\d+ d\)$/m', $this->summary());
    }

    public function testBeforeTheCutoverMainAndTheMaintenanceBranchAreBothWatched(): void
    {
        $gap = $this->gap(['THELIACMS_BRANCHES' => 'main 2.x', 'MAX_AGE_DAYS' => '100000']);

        self::assertSame(0, $gap->getExitCode(), $gap->getErrorOutput().$gap->getOutput());
        self::assertStringContainsString('| `main` | 1 | 1 | clean |', $this->summary());
        self::assertStringContainsString('| `2.x` | 1 | 1 | clean |', $this->summary());
        self::assertMatchesRegularExpression('/Releases not merged: 2\.0\.1 \(\d+ d\) 3\.0\.0 \(\d+ d\)$/m', $this->summary());
    }

    public function testAWatchedBranchTheliaCmsDoesNotHaveIsReportedAbsent(): void
    {
        $gap = $this->gap(['THELIACMS_BRANCHES' => '9.x 2.x', 'MAX_AGE_DAYS' => '100000']);

        self::assertSame(0, $gap->getExitCode(), $gap->getErrorOutput().$gap->getOutput());
        self::assertStringContainsString('| `9.x` | absent | | |', $this->summary());
        self::assertStringContainsString('| `2.x` | 1 | 1 | clean |', $this->summary());
    }

    public function testAFixOfTheMaintenanceBranchMergedHereIsNoLongerReported(): void
    {
        $this->gap(['THELIACMS_BRANCHES' => '2.x']);
        $this->git($this->here, ['-c', 'user.name=Here', '-c', 'user.email=here@example.org', 'merge', '--quiet', '--no-edit', 'refs/theliacms/2.x']);
        $this->files->remove($this->summary);

        $gap = $this->gap(['THELIACMS_BRANCHES' => '2.x']);

        self::assertSame(0, $gap->getExitCode(), $gap->getErrorOutput().$gap->getOutput());
        self::assertStringContainsString('| `2.x` | 0 | 2 | nothing to merge |', $this->summary());
        self::assertStringContainsString('Releases not merged: none', $this->summary());
    }

    public function testTheFilesInConflictAreNamedWithTheirBranch(): void
    {
        $this->commit($this->here, 'module.txt', 'the module, moved here');

        $gap = $this->gap(['THELIACMS_BRANCHES' => '2.x', 'MAX_AGE_DAYS' => '100000']);

        self::assertSame(0, $gap->getExitCode(), $gap->getErrorOutput().$gap->getOutput());
        self::assertStringContainsString('| `2.x` | 1 | 2 | conflicts |', $this->summary());
        self::assertStringContainsString('- `2.x`: `module.txt`', $this->summary());
        self::assertSame('', $this->git($this->here, ['status', '--porcelain']), 'The trial merge leaves this repository as it was.');
    }

    /**
     * @param array<string, string|false> $environment
     */
    private function gap(array $environment): Process
    {
        $process = new Process(
            ['bash', BundleFiles::path('.github/scripts/theliacms-gap.sh')],
            $this->here,
            ['THELIACMS_URL' => $this->theliaCms, 'GITHUB_STEP_SUMMARY' => $this->summary, ...$environment],
        );
        $process->run();

        return $process;
    }

    private function summary(): string
    {
        return is_file($this->summary) ? (string) file_get_contents($this->summary) : '';
    }

    private function commit(string $directory, string $file, string $content): void
    {
        $this->files->dumpFile($directory.'/'.$file, $content);
        $this->git($directory, ['add', $file]);
        $this->git($directory, ['-c', 'user.name=Gap', '-c', 'user.email=gap@example.org', 'commit', '--quiet', '-m', $content]);
    }

    /**
     * @param list<string> $arguments
     */
    private function git(string $directory, array $arguments): string
    {
        $process = new Process(['git', ...$arguments], $directory, ['GIT_AUTHOR_DATE' => self::OLD_DATE, 'GIT_COMMITTER_DATE' => self::OLD_DATE]);
        $process->mustRun();

        return $process->getOutput();
    }
}

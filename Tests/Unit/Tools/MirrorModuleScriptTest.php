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
 * `tools/release/mirror-module.sh` makes a checkout of TheliaCMS hold the module of this repository at a commit: a
 * throwaway git repository stands for TheliaCMS, the script plays on HEAD of this clone.
 */
final class MirrorModuleScriptTest extends TestCase
{
    private string $theliaCms;

    private string $plain = '';

    private string $inside = '';

    private Filesystem $files;

    protected function setUp(): void
    {
        if (!is_dir(BundleFiles::path('.git'))) {
            self::markTestSkipped('The script mirrors a commit of this repository: it needs its history.');
        }

        $this->files = new Filesystem();
        $this->theliaCms = sys_get_temp_dir().'/mirror-module-'.bin2hex(random_bytes(4));

        $this->files->mkdir($this->theliaCms);
        $this->git($this->theliaCms, ['init', '--quiet']);

        foreach (['LICENSE' => 'licence', 'LICENSE.GPL' => 'gpl', 'REVIEW.md' => 'review', '.claude/x' => 'x', '.github/workflows/ci.yml' => 'the CI of TheliaCMS', '.github/autre.yml' => 'another', 'Content/Old.php' => 'old', 'Config/module.xml' => 'old module.xml'] as $path => $content) {
            $this->files->dumpFile($this->theliaCms.'/'.$path, $content);
        }

        $this->git($this->theliaCms, ['add', '.']);
        $this->git($this->theliaCms, ['-c', 'user.name=Mirror', '-c', 'user.email=mirror@example.org', 'commit', '--quiet', '-m', 'TheliaCMS']);
    }

    protected function tearDown(): void
    {
        if (isset($this->files)) {
            $this->files->remove(array_filter([$this->theliaCms, $this->plain, $this->inside]));
        }
    }

    public function testTheModuleOfTheCommitIsWrittenAtTheRootAndWhatTheliaCmsKeepsStays(): void
    {
        $process = $this->mirror([$this->theliaCms]);

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());

        // What the module holds, the tests and the files of a repository of its own included.
        foreach (['Config/module.xml', 'composer.json', 'TheliaCMS.php', '.gitattributes', '.gitignore', 'Tests/Unit/Module/ModuleArchiveTest.php', 'phpunit.xml.dist'] as $path) {
            self::assertFileExists($this->theliaCms.'/'.$path, $path.' is copied from the module.');
            self::assertSame($this->committed('thelia-module/'.$path), file_get_contents($this->theliaCms.'/'.$path), $path.' is the file of the commit.');
        }

        // The execution bit is the one of the commit.
        self::assertTrue(is_executable($this->theliaCms.'/Tests/Browser/sample-site/save.sh'), 'A script of the module stays executable.');
        self::assertFalse(is_executable($this->theliaCms.'/composer.json'));

        // What TheliaCMS keeps.
        foreach (['LICENSE' => 'licence', 'LICENSE.GPL' => 'gpl', 'REVIEW.md' => 'review', '.claude/x' => 'x', '.github/autre.yml' => 'another'] as $path => $content) {
            self::assertSame($content, @file_get_contents($this->theliaCms.'/'.$path), $path.' is kept.');
        }

        // A file of the module at the path of one of TheliaCMS replaces it.
        self::assertSame($this->committed('thelia-module/.github/workflows/ci.yml'), file_get_contents($this->theliaCms.'/.github/workflows/ci.yml'));
        self::assertSame($this->committed('thelia-module/Config/module.xml'), file_get_contents($this->theliaCms.'/Config/module.xml'));

        // What neither the module nor TheliaCMS keeps goes.
        self::assertFileDoesNotExist($this->theliaCms.'/Content/Old.php');

        // The files of the repository around the module are not copied.
        self::assertFileDoesNotExist($this->theliaCms.'/src/OpenStudioCmsBundle.php');
        self::assertFileDoesNotExist($this->theliaCms.'/thelia-module');

        self::assertStringContainsString('== git status --short', $process->getOutput());
        self::assertStringContainsString('== git diff --stat', $process->getOutput());
    }

    public function testASecondRunOverTheCommittedMirrorChangesNothing(): void
    {
        self::assertSame(0, $this->mirror([$this->theliaCms])->getExitCode());
        $this->git($this->theliaCms, ['add', '-A']);
        $this->git($this->theliaCms, ['-c', 'user.name=Mirror', '-c', 'user.email=mirror@example.org', 'commit', '--quiet', '-m', 'Mirror']);

        $second = $this->mirror([$this->theliaCms]);

        self::assertSame(0, $second->getExitCode(), $second->getErrorOutput());
        self::assertSame('', trim($this->git($this->theliaCms, ['status', '--porcelain'])));
    }

    public function testACheckoutWithUncommittedChangesIsRefusedAndLeftAsItIs(): void
    {
        $this->files->dumpFile($this->theliaCms.'/Content/Old.php', 'edited by hand');

        $process = $this->mirror([$this->theliaCms]);

        self::assertSame(2, $process->getExitCode());
        self::assertStringContainsString('uncommitted changes', $process->getErrorOutput());
        self::assertSame('edited by hand', file_get_contents($this->theliaCms.'/Content/Old.php'));
        self::assertSame('old module.xml', file_get_contents($this->theliaCms.'/Config/module.xml'), 'Nothing of the module was written.');
    }

    public function testACheckoutThatIsThisRepositoryOrInsideItIsRefused(): void
    {
        // A repository of its own inside this one stands for it: were the refusal gone, the script would only rewrite
        // this throwaway, never the clone.
        $this->inside = BundleFiles::path('var/mirror-inside-'.bin2hex(random_bytes(4)));
        $this->files->mirror($this->theliaCms, $this->inside);

        $process = $this->mirror([$this->inside]);

        self::assertSame(2, $process->getExitCode());
        self::assertStringContainsString('this repository', $process->getErrorOutput());
        self::assertFileExists($this->inside.'/Content/Old.php', 'Nothing was touched.');
    }

    public function testADirectoryThatIsNotARepositoryAndAnUnknownRefAreRefused(): void
    {
        $this->plain = sys_get_temp_dir().'/mirror-plain-'.bin2hex(random_bytes(4));
        $this->files->mkdir($this->plain);

        $plain = $this->mirror([$this->plain]);
        self::assertSame(2, $plain->getExitCode());
        self::assertStringContainsString('not a git repository', $plain->getErrorOutput());

        $unknown = $this->mirror([$this->theliaCms, 'no-such-ref-'.bin2hex(random_bytes(3))]);
        self::assertSame(2, $unknown->getExitCode());
        self::assertStringContainsString('unknown ref', $unknown->getErrorOutput());
        self::assertFileDoesNotExist($this->theliaCms.'/composer.json');
    }

    /**
     * @param list<string> $arguments
     */
    private function mirror(array $arguments): Process
    {
        $process = new Process(['bash', BundleFiles::path('tools/release/mirror-module.sh'), ...$arguments]);
        $process->run();

        return $process;
    }

    /**
     * @param list<string> $arguments
     */
    private function git(string $directory, array $arguments): string
    {
        $process = new Process(['git', ...$arguments], $directory);
        $process->mustRun();

        return $process->getOutput();
    }

    private function committed(string $path): string
    {
        return $this->git(BundleFiles::root(), ['show', 'HEAD:'.$path]);
    }
}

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

namespace OpenStudio\CmsBundle\Tests\Unit\ImportExport;

use OpenStudio\CmsBundle\ImportExport\Archive\ArchiveLimits;
use OpenStudio\CmsBundle\ImportExport\Archive\ArchiveRefusedException;
use OpenStudio\CmsBundle\ImportExport\Archive\FileRefusal;
use OpenStudio\CmsBundle\ImportExport\Archive\FileRefusedException;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchive;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchives;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteExport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

/**
 * What an archive received may and may not make this server read.
 */
#[RequiresPhpExtension('zip')]
final class SiteArchiveTest extends TestCase
{
    /** @var list<string> */
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testAFileIsReadAndGoesWithTheArchive(): void
    {
        $archive = $this->open(['media/cover.png' => 'the bytes']);
        $received = $archive->fetch(SiteArchive::MEDIA, 'media/cover.png', hash('sha256', 'the bytes'), 100);

        self::assertSame('the bytes', file_get_contents($received));
        self::assertSame('0700', substr(\sprintf('%o', fileperms(\dirname($received))), -4));

        $archive->close();
        self::assertDirectoryDoesNotExist(\dirname($received));
    }

    #[DataProvider('pathsNoExportWrites')]
    public function testAPathNoExportWritesIsRefusedEvenWhenTheArchiveHoldsIt(string $path): void
    {
        $this->assertRefused(FileRefusal::Path, $this->open([$path => 'x']), $path, 'x');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pathsNoExportWrites(): iterable
    {
        yield 'climbing' => ['media/../../etc/passwd'];
        yield 'climbing from the start' => ['../media/a.png'];
        yield 'absolute' => ['/media/a.png'];
        yield 'the other folder' => ['documents/a.pdf'];
        yield 'a folder below' => ['media/below/a.png'];
        yield 'a hidden file' => ['media/.htaccess'];
        yield 'a backslash' => ['media/..\\a.png'];
        yield 'the document' => ['site.json'];
        yield 'a line end' => ["media/a.png\n"];
        yield 'a wrapper' => ['php://filter/media/a.png'];
    }

    public function testAFileOfAnotherContentOrAbsentIsRefused(): void
    {
        $archive = $this->open(['media/cover.png' => 'the bytes']);

        $this->assertRefused(FileRefusal::Checksum, $archive, 'media/cover.png', 'other bytes');
        $this->assertRefused(FileRefusal::Missing, $archive, 'media/absent.png', 'any');
    }

    public function testAFileAboveItsCeilingIsRefusedWhateverItsHeaderSays(): void
    {
        $bytes = str_repeat('a', 300_000);
        $path = $this->write(['media/bomb.png' => $bytes]);

        $this->assertRefused(FileRefusal::TooHeavy, (new SiteArchives(new ArchiveLimits()))->open($path), 'media/bomb.png', $bytes, 1_000);

        // The size once uncompressed, in the two headers, says 10 bytes.
        file_put_contents($path, str_replace(pack('V', 300_000), pack('V', 10), (string) file_get_contents($path), $changed));
        self::assertGreaterThanOrEqual(2, $changed);
        $archive = (new SiteArchives(new ArchiveLimits()))->open($path);

        try {
            $archive->fetch(SiteArchive::MEDIA, 'media/bomb.png', hash('sha256', $bytes), 1_000);
            self::fail('The file is refused.');
        } catch (FileRefusedException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testTheCeilingOfTheWholeCountsEveryReading(): void
    {
        $archive = $this->open(['media/a.png' => str_repeat('a', 400)], new ArchiveLimits(maximumBytes: 1_000));
        $fetch = static fn (): string => $archive->fetch(SiteArchive::MEDIA, 'media/a.png', hash('sha256', str_repeat('a', 400)), 500);
        $fetch();
        $fetch();
        $archive->startOver();
        $fetch();
        $fetch();

        $this->expectException(ArchiveRefusedException::class);
        $this->expectExceptionMessage('openstudio_cms.transfer_max_bytes');
        $fetch();
    }

    public function testAnArchiveOfTooManyFilesOrThatNamesTooManyIsRefused(): void
    {
        $archive = $this->open(['media/a.png' => 'a'], new ArchiveLimits(maximumFiles: 2));

        try {
            foreach ([1, 2, 3] as $ignored) {
                $archive->fetch(SiteArchive::MEDIA, 'media/a.png', hash('sha256', 'a'), 10);
            }

            self::fail('The third is refused.');
        } catch (ArchiveRefusedException $exception) {
            self::assertStringContainsString('openstudio_cms.transfer_max_files', $exception->getMessage());
        }

        $this->expectException(ArchiveRefusedException::class);
        $this->open(['media/a.png' => 'a', 'media/b.png' => 'b', 'media/c.png' => 'c'], new ArchiveLimits(maximumFiles: 2));
    }

    public function testAZipThatIsNotASiteIsRefused(): void
    {
        $this->expectException(ArchiveRefusedException::class);
        $this->expectExceptionMessage('site.json');
        $this->open(['readme.txt' => 'hello'])->document();
    }

    public function testAFileThatIsNotAZipIsRefused(): void
    {
        $path = $this->temporaryPath();
        file_put_contents($path, '{"format":"thelia-cms"}');
        self::assertFalse(SiteArchives::isArchive($path));

        $this->expectException(ArchiveRefusedException::class);
        (new SiteArchives(new ArchiveLimits()))->open($path);
    }

    public function testAnExportThatFailsLeavesNothing(): void
    {
        $path = $this->temporaryPath();
        file_put_contents($path, 'the former export');

        try {
            (new SiteArchives(new ArchiveLimits()))->write($path, new SiteExport(['pages' => []], ['media/a.png' => $path.'-absent']));
            self::fail('A file is missing.');
        } catch (\RuntimeException) {
        }

        self::assertSame('the former export', file_get_contents($path));
        self::assertSame([], glob($path.'.*'));
    }

    public function testTheSiteSetsTheCeilings(): void
    {
        self::assertEquals(new ArchiveLimits(1_073_741_824, 5_000), ArchiveLimits::fromParameters(new ParameterBag()));
        self::assertEquals(new ArchiveLimits(10, 3), ArchiveLimits::fromParameters(new ParameterBag(['openstudio_cms.transfer_max_bytes' => 10, 'openstudio_cms.transfer_max_files' => 3])));

        $this->expectException(\InvalidArgumentException::class);
        new ArchiveLimits(maximumBytes: 0);
    }

    private function assertRefused(FileRefusal $refusal, SiteArchive $archive, string $path, string $content, int $ceiling = 1_000_000): void
    {
        try {
            $archive->fetch(SiteArchive::MEDIA, $path, hash('sha256', $content), $ceiling);
        } catch (FileRefusedException $exception) {
            self::assertSame($refusal, $exception->refusal);

            return;
        }

        self::fail('The file is refused.');
    }

    /**
     * @param array<string, string> $files
     */
    private function open(array $files, ArchiveLimits $limits = new ArchiveLimits()): SiteArchive
    {
        return (new SiteArchives($limits))->open($this->write($files));
    }

    /**
     * @param array<string, string> $files
     */
    private function write(array $files): string
    {
        $path = $this->temporaryPath();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }

        self::assertTrue($zip->close());

        return $path;
    }

    private function temporaryPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cms-archive-');
        self::assertIsString($path);
        $this->paths[] = $path;

        return $path;
    }
}

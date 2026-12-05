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

namespace OpenStudio\CmsBundle\Tests\Contract\Media;

use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use OpenStudio\CmsBundle\Media\Library\UnreadableSvgException;
use OpenStudio\CmsBundle\Media\Library\UnreadableSvgReason;
use OpenStudio\CmsBundle\Media\Library\UnsupportedMediaException;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;
use OpenStudio\CmsBundle\Tests\Support\Mp4Videos;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The contract of the intake of the media library: what it accepts, how it
 * names and reads what it keeps, and what it refuses without writing anything.
 * Written once for every adapter that reads a file; a double that only stores
 * rasters and videos does not run it.
 */
trait MediaIntakeContract
{
    private const string SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

    /** The library of the host, holding no record. Always the same object in a test. */
    abstract protected function library(): MediaLibrary;

    /**
     * The names of the files in the directory that holds every file of the library.
     *
     * @return list<string>
     */
    abstract protected function storedFiles(): array;

    /** How many records the library holds. */
    abstract protected function recordCount(): int;

    /**
     * @return iterable<string, array{string, string, string}> a kind of file, its MIME type, the extension it is stored under
     */
    public static function acceptedTypes(): iterable
    {
        yield 'BMP' => ['bmp', 'image/bmp', 'bmp'];
        yield 'GIF' => ['gif', 'image/gif', 'gif'];
        yield 'JPEG' => ['jpeg', 'image/jpeg', 'jpg'];
        yield 'PNG' => ['png', 'image/png', 'png'];
        yield 'WebP' => ['webp', 'image/webp', 'webp'];
        yield 'SVG' => ['svg', 'image/svg+xml', 'svg'];
        yield 'MP4' => ['mp4', 'video/mp4', 'mp4'];
        yield 'QuickTime' => ['mov', 'video/quicktime', 'mov'];
        yield 'WebM' => ['webm', 'video/webm', 'webm'];
    }

    /**
     * @return iterable<string, array{string, string}> a raster format and its MIME type
     */
    public static function rasterTypes(): iterable
    {
        yield 'BMP' => ['bmp', 'image/bmp'];
        yield 'GIF' => ['gif', 'image/gif'];
        yield 'JPEG' => ['jpeg', 'image/jpeg'];
        yield 'PNG' => ['png', 'image/png'];
        yield 'WebP' => ['webp', 'image/webp'];
    }

    /**
     * @return iterable<string, array{string, string}> a video kind and its MIME type
     */
    public static function videoTypes(): iterable
    {
        yield 'MP4' => ['mp4', 'video/mp4'];
        yield 'QuickTime' => ['mov', 'video/quicktime'];
        yield 'WebM' => ['webm', 'video/webm'];
    }

    #[DataProvider('acceptedTypes')]
    public function testEveryAcceptedTypeIsStoredUnderAnExtensionOfItsOwn(string $kind, string $mimeType, string $extension): void
    {
        $record = $this->library()->store($this->intakeFile($kind, 'upload.bin'), 'Accepted', 'fr_FR');

        self::assertMatchesRegularExpression('/^[0-9a-f]{20}\.'.$extension.'$/', (string) $record->fileName);
        self::assertSame($mimeType, $record->mimeType);
        self::assertSame(\in_array($mimeType, MediaRecord::VIDEO_TYPES, true), $record->isVideo());
        self::assertFileExists((string) $this->library()->pathOf($record));
        self::assertContains($record->fileName, $this->storedFiles());
    }

    #[DataProvider('acceptedTypes')]
    public function testTheTypeIsReadFromTheContentWhateverTheNameSays(string $kind, string $mimeType, string $extension): void
    {
        $record = $this->library()->store($this->intakeFile($kind, 'misleading.'.('png' === $extension ? 'mp4' : 'png')), null, 'fr_FR');

        self::assertSame($mimeType, $record->mimeType);
        self::assertSame($extension, $record->extension());
    }

    public function testTheSubmittedExtensionIsNeitherKeptNorNeeded(): void
    {
        $library = $this->library();

        $withoutExtension = $library->store(MediaFiles::raster('png', name: 'photo'), 'A', 'fr_FR');
        $uppercase = $library->store(MediaFiles::raster('jpeg', name: 'PHOTO.PNG'), 'B', 'fr_FR');
        $video = $library->store(MediaFiles::mp4('movie.jpg'), 'C', 'fr_FR');

        self::assertSame(['png', 'jpg', 'mp4'], [$withoutExtension->extension(), $uppercase->extension(), $video->extension()]);
        self::assertSame(['image/png', 'image/jpeg', 'video/mp4'], [$withoutExtension->mimeType, $uppercase->mimeType, $video->mimeType]);
    }

    public function testAnotherTypeIsRefusedWithAMessageThatNamesIt(): void
    {
        try {
            $this->library()->store(MediaFiles::pdf('paper.png'), 'Paper', 'fr_FR');
            self::fail('A PDF was stored.');
        } catch (UnsupportedMediaException $exception) {
            self::assertStringContainsString('application/pdf', $exception->getMessage());
        }
    }

    public function testARasterThatDoesNotDecodeIsRefused(): void
    {
        $this->expectException(UnsupportedMediaException::class);

        $this->library()->store(MediaFiles::upload("\xFF\xD8\xFF\xE0".str_repeat("\0", 60), 'photo.jpg'), 'Broken', 'fr_FR');
    }

    public function testAVideoIsNotDecodedAndATextFileNamedAsOneIsRefused(): void
    {
        $library = $this->library();

        // The bytes of this file hold a header and no picture: it is kept as sent.
        $stored = $library->store(MediaFiles::mp4('bare.mp4'), 'Bare', 'fr_FR');
        self::assertTrue($stored->isVideo());

        foreach (['faux.mp4', 'faux.mov', 'faux.webm'] as $name) {
            try {
                $library->store(MediaFiles::text($name), 'Faux', 'fr_FR');
                self::fail($name.' was stored.');
            } catch (UnsupportedMediaException $exception) {
                self::assertStringContainsString('text/plain', $exception->getMessage(), $name);
            }
        }
    }

    public function testARefusalWritesNothing(): void
    {
        $library = $this->library();
        $files = $this->storedFiles();
        $records = $this->recordCount();

        foreach ([
            static fn (): UploadedFile => MediaFiles::pdf('paper.png'),
            static fn (): UploadedFile => MediaFiles::text('faux.mp4'),
            static fn (): UploadedFile => MediaFiles::upload("\xFF\xD8\xFF\xE0".str_repeat("\0", 60), 'broken.jpg'),
            static fn (): UploadedFile => MediaFiles::svg('<svg xmlns="'.self::SVG_NAMESPACE.'"><rect></svg>', 'torn.svg'),
        ] as $makeFile) {
            try {
                $library->store($makeFile(), 'Refused', 'fr_FR');
                self::fail('A file that must be refused was stored.');
            } catch (UnsupportedMediaException|UnreadableSvgException) {
                // Refused, as expected.
            }
        }

        self::assertSame($files, $this->storedFiles());
        self::assertSame($records, $this->recordCount());
    }

    public function testARefusedReplacementLeavesTheRecordAndItsFileAsTheyWere(): void
    {
        $library = $this->library();
        $bytes = MediaFiles::rasterBytes('png', 11, 5);
        $record = $library->store(MediaFiles::upload($bytes, 'kept.png'), 'Kept', 'fr_FR');
        $path = (string) $library->pathOf($record);
        $files = $this->storedFiles();
        $records = $this->recordCount();

        foreach ([
            static fn (): UploadedFile => MediaFiles::pdf('paper.png'),
            static fn (): UploadedFile => MediaFiles::text('faux.mp4'),
            static fn (): UploadedFile => MediaFiles::upload("\xFF\xD8\xFF\xE0".str_repeat("\0", 60), 'broken.jpg'),
            static fn (): UploadedFile => MediaFiles::svg('<svg xmlns="'.self::SVG_NAMESPACE.'"><rect></svg>', 'torn.svg'),
        ] as $makeFile) {
            try {
                $library->replace($record->id, $makeFile(), 'fr_FR');
                self::fail('A file that must be refused replaced the image.');
            } catch (UnsupportedMediaException|UnreadableSvgException) {
                // Refused, as expected.
            }
        }

        self::assertEquals($record, $library->find($record->id));
        self::assertSame($bytes, file_get_contents($path));
        self::assertSame($files, $this->storedFiles());
        self::assertSame($records, $this->recordCount());
    }

    #[DataProvider('rasterTypes')]
    public function testWidthHeightWeightAndTypeOfARasterAreReadFromTheFile(string $format, string $mimeType): void
    {
        /** @var 'png'|'jpeg'|'gif'|'bmp'|'webp' $format */
        $bytes = MediaFiles::rasterBytes($format, 13, 7);

        $record = $this->library()->store(MediaFiles::upload($bytes, 'read.'.$format), 'Read', 'fr_FR');

        self::assertSame([13, 7, \strlen($bytes), $mimeType], [$record->width, $record->height, $record->weight, $record->mimeType]);
        self::assertSame(filesize((string) $this->library()->pathOf($record)), $record->weight);
    }

    #[DataProvider('videoTypes')]
    public function testAVideoKeepsNoDimensions(string $kind, string $mimeType): void
    {
        $file = $this->intakeFile($kind, 'clip.'.$kind);
        $size = (int) filesize($file->getPathname());

        $record = $this->library()->store($file, 'Clip', 'fr_FR');

        self::assertSame([null, null, $size, $mimeType], [$record->width, $record->height, $record->weight, $record->mimeType]);
    }

    public function testNeitherTheDimensionsNorTheWeightOfAFileHaveACeiling(): void
    {
        $library = $this->library();

        $wide = $library->store(MediaFiles::raster('png', 9000, 1, 'wide.png'), 'Wide', 'fr_FR');
        $heavy = $library->store(Mp4Videos::weighing(30 * 1024 * 1024, 'heavy.mp4'), 'Heavy', 'fr_FR');

        self::assertSame([9000, 1], [$wide->width, $wide->height]);
        self::assertSame(30 * 1024 * 1024, $heavy->weight);
        self::assertTrue($heavy->isVideo());
    }

    public function testAnAnimatedGifIsAcceptedAndStoredWithItsDimensions(): void
    {
        $bytes = MediaFiles::animatedGifBytes(8, 6);
        self::assertSame(2, substr_count($bytes, "\x21\xF9\x04"), 'The fixture holds two frames.');

        $record = $this->library()->store(MediaFiles::upload($bytes, 'loop.gif'), 'Loop', 'fr_FR');

        self::assertSame(['image/gif', 8, 6, 'gif'], [$record->mimeType, $record->width, $record->height, $record->extension()]);
        self::assertFileExists((string) $this->library()->pathOf($record));
    }

    public function testADrawingIsStoredCleanedWhenTheCleaningRemovedSomething(): void
    {
        $dirty = '<svg xmlns="'.self::SVG_NAMESPACE.'" viewBox="0 0 20 10"><script>alert(1)</script><rect width="5" height="5" onclick="alert(2)"/></svg>';

        $record = $this->library()->store(MediaFiles::svg($dirty, 'dirty.svg'), 'Dirty', 'fr_FR');
        $stored = (string) file_get_contents((string) $this->library()->pathOf($record));

        self::assertStringNotContainsString('script', $stored);
        self::assertStringNotContainsString('onclick', $stored);
        self::assertStringContainsString('<rect', $stored);
        self::assertSame(\strlen($stored), $record->weight);
        self::assertSame(['image/svg+xml', 20, 10], [$record->mimeType, $record->width, $record->height]);
        self::assertTrue($record->isSvg());
    }

    public function testADrawingThatNeededNoChangeKeepsItsExactBytes(): void
    {
        $clean = '<svg xmlns="'.self::SVG_NAMESPACE.'" viewBox="0 0 120.6 60.4"><title>Mark</title><rect width="10" height="10"/></svg>';

        $record = $this->library()->store(MediaFiles::svg($clean, 'clean.svg'), 'Clean', 'fr_FR');

        self::assertSame($clean, file_get_contents((string) $this->library()->pathOf($record)));
        self::assertSame(\strlen($clean), $record->weight);
    }

    public function testTheDimensionsOfADrawingComeFromItsViewBoxRoundedAndOneAtLeast(): void
    {
        $library = $this->library();
        $rounded = $library->store(MediaFiles::svg('<svg xmlns="'.self::SVG_NAMESPACE.'" viewBox="0 0 120.6 60.4"><rect width="1" height="1"/></svg>'), 'Rounded', 'fr_FR');
        $tiny = $library->store(MediaFiles::svg('<svg xmlns="'.self::SVG_NAMESPACE.'" viewBox="0 0 0.3 0.4"><rect width="1" height="1"/></svg>'), 'Tiny', 'fr_FR');
        $offset = $library->store(MediaFiles::svg('<svg xmlns="'.self::SVG_NAMESPACE.'" viewBox="10 20 64 32"><rect width="1" height="1"/></svg>'), 'Offset', 'fr_FR');

        self::assertSame([121, 60], [$rounded->width, $rounded->height]);
        self::assertSame([1, 1], [$tiny->width, $tiny->height]);
        self::assertSame([64, 32], [$offset->width, $offset->height]);
    }

    public function testADrawingThatCannotBeKeptIsRefusedWithItsReason(): void
    {
        try {
            $this->library()->store(MediaFiles::svg('<svg xmlns="'.self::SVG_NAMESPACE.'"><rect></svg>', 'torn.svg'), 'Torn', 'fr_FR');
            self::fail('A malformed drawing was stored.');
        } catch (UnreadableSvgException $exception) {
            self::assertSame(UnreadableSvgReason::MalformedXml, $exception->reason);
        }

        try {
            $this->library()->store(MediaFiles::svg('<!DOCTYPE svg [<!ENTITY a "b">]><svg xmlns="'.self::SVG_NAMESPACE.'" viewBox="0 0 1 1"><text>&a;</text></svg>', 'entity.svg'), 'Entity', 'fr_FR');
            self::fail('A drawing with a declared entity was stored.');
        } catch (UnreadableSvgException $exception) {
            self::assertContains($exception->reason, [UnreadableSvgReason::Doctype, UnreadableSvgReason::Entity]);
        }

        try {
            $this->library()->store(MediaFiles::svg('<svg xmlns="'.self::SVG_NAMESPACE.'"><rect width="1" height="1"/></svg>', 'unsized.svg'), 'Unsized', 'fr_FR');
            self::fail('A drawing with no dimension was stored.');
        } catch (UnreadableSvgException $exception) {
            self::assertSame(UnreadableSvgReason::NoDimensions, $exception->reason);
        }
    }

    private function intakeFile(string $kind, string $name): UploadedFile
    {
        return match ($kind) {
            'bmp', 'gif', 'jpeg', 'png', 'webp' => MediaFiles::raster($kind, 6, 5, $name),
            'svg' => MediaFiles::svg('<svg xmlns="'.self::SVG_NAMESPACE.'" viewBox="0 0 30 20"><rect width="1" height="1"/></svg>', $name),
            'mp4' => MediaFiles::mp4($name),
            'mov' => MediaFiles::quickTime($name),
            'webm' => MediaFiles::webm($name),
            default => throw new \InvalidArgumentException('Unknown kind '.$kind),
        };
    }
}

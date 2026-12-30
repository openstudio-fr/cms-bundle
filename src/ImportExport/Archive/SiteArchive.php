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

namespace OpenStudio\CmsBundle\ImportExport\Archive;

use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\UnreadableExportException;
use OpenStudio\CmsBundle\Locale\TranslatableText;
use Symfony\Component\Filesystem\Filesystem;

/**
 * An archive received, which is not trusted: it is never extracted. A file is read when the document names it, through a
 * stream, its bytes counted as they come (the header of a zip says what its author wants), into a temporary folder that
 * goes with this object.
 */
final class SiteArchive
{
    public const string DOCUMENT = 'site.json';
    public const string MEDIA = 'media/';
    public const string DOCUMENTS = 'documents/';
    public const string FONTS = 'fonts/';

    /** Bytes of the document itself, which is held in memory. */
    private const int MAXIMUM_DOCUMENT_BYTES = 67_108_864;

    private const int CHUNK = 65_536;

    private int $bytesRead = 0;
    private int $filesRead = 0;
    private ?string $directory = null;

    /**
     * @throws ArchiveRefusedException
     */
    public function __construct(
        private readonly \ZipArchive $zip,
        private readonly ArchiveLimits $limits,
    ) {
        if ($zip->numFiles > $limits->maximumFiles) {
            throw ArchiveRefusedException::because('This archive holds %d files, and this site reads up to %d. The parameter %s raises the ceiling.', $zip->numFiles, $limits->maximumFiles, ArchiveLimits::MAXIMUM_FILES);
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    /**
     * @throws ArchiveRefusedException   when the archive holds no document
     * @throws UnreadableExportException when the document is not one this module reads
     */
    public function document(): SiteDocument
    {
        $this->startOver();

        try {
            $path = $this->read(self::DOCUMENT, self::MAXIMUM_DOCUMENT_BYTES);
        } catch (FileRefusedException $exception) {
            throw new ArchiveRefusedException(TranslatableText::of('This archive is not the export of a site. %s: %s', self::DOCUMENT, TranslatableText::of($exception->refusal->message())), $exception);
        }

        try {
            return SiteDocument::fromJson((string) file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    /** Counts from nothing again: an archive simulated is then imported. */
    public function startOver(): void
    {
        $this->bytesRead = 0;
        $this->filesRead = 0;
    }

    /**
     * The file the document names, copied to a temporary place where the caller may move it from.
     *
     * @param self::MEDIA|self::DOCUMENTS|self::FONTS $folder the only one it may come from
     *
     * @throws FileRefusedException    when this file is left out
     * @throws ArchiveRefusedException when the archive as a whole is above its ceilings
     */
    public function fetch(string $folder, string $path, string $sha256, int $maximumBytes): string
    {
        // One level, no name that starts with a dot: what an export writes, and nothing that climbs.
        if (1 !== preg_match('#^'.$folder.'[A-Za-z0-9_][A-Za-z0-9._-]{0,254}$#D', $path)) {
            throw new FileRefusedException(FileRefusal::Path);
        }

        $received = $this->read($path, $maximumBytes);

        if (!hash_equals(strtolower($sha256), (string) hash_file('sha256', $received))) {
            unlink($received);

            throw new FileRefusedException(FileRefusal::Checksum);
        }

        return $received;
    }

    public function close(): void
    {
        if (null !== $this->directory) {
            (new Filesystem())->remove($this->directory);
            $this->directory = null;
        }
    }

    private function read(string $path, int $maximumBytes): string
    {
        // Counted by reading, not by file: a document may name the same one many times.
        if (++$this->filesRead > $this->limits->maximumFiles) {
            throw ArchiveRefusedException::because('The document of this archive names more than %d files. The parameter %s raises the ceiling.', $this->limits->maximumFiles, ArchiveLimits::MAXIMUM_FILES);
        }

        if (false === $this->zip->locateName($path)) {
            throw new FileRefusedException(FileRefusal::Missing);
        }

        $source = @$this->zip->getStream($path);

        if (false === $source) {
            throw new FileRefusedException(FileRefusal::Unreadable);
        }

        $received = $this->temporaryPath();
        $target = fopen($received, 'x');
        \assert(false !== $target);
        $bytes = 0;

        try {
            while (!feof($source)) {
                $chunk = @fread($source, self::CHUNK);

                if (false === $chunk) {
                    throw new FileRefusedException(FileRefusal::Unreadable);
                }

                if ('' === $chunk) {
                    break;
                }

                $bytes += \strlen($chunk);
                $this->bytesRead += \strlen($chunk);

                if ($this->bytesRead > $this->limits->maximumBytes) {
                    throw ArchiveRefusedException::because('The files of this archive are heavier than the %d bytes this site reads. The parameter %s raises the ceiling.', $this->limits->maximumBytes, ArchiveLimits::MAXIMUM_BYTES);
                }

                if ($bytes > $maximumBytes) {
                    throw new FileRefusedException(FileRefusal::TooHeavy);
                }

                if (\strlen($chunk) !== fwrite($target, $chunk)) {
                    throw new \RuntimeException('A file of the archive could not be copied to the temporary folder of the server.');
                }
            }
        } catch (\Throwable $throwable) {
            fclose($target);
            unlink($received);

            throw $throwable;
        } finally {
            fclose($source);
        }

        fclose($target);

        return $received;
    }

    private function temporaryPath(): string
    {
        if (null === $this->directory) {
            $directory = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'openstudio-cms-transfer-'.bin2hex(random_bytes(8));
            (new Filesystem())->mkdir($directory, 0o700);
            $this->directory = $directory;
        }

        return $this->directory.\DIRECTORY_SEPARATOR.bin2hex(random_bytes(8));
    }
}

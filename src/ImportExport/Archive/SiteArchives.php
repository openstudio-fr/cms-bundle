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

/**
 * Writes the archive of a site and opens the one of another: `site.json`, the images and videos under `media/`, the
 * documents of the pages under `documents/`, the uploaded fonts the styles write with under `fonts/`.
 */
final readonly class SiteArchives
{
    /** The first four bytes of a zip that holds a file. */
    private const string SIGNATURE = "PK\x03\x04";

    public function __construct(private ArchiveLimits $limits)
    {
    }

    /** Whether this server reads and writes zips: the PHP extension is a suggestion. */
    public static function isAvailable(): bool
    {
        return \extension_loaded('zip');
    }

    /** Whether the file is a zip, by its content and never by its name. */
    public static function isArchive(string $path): bool
    {
        return self::SIGNATURE === @file_get_contents($path, length: 4);
    }

    /**
     * @throws ArchiveRefusedException when the file is not an archive this server reads
     */
    public function open(string $path): SiteArchive
    {
        self::assertAvailable();

        $zip = new \ZipArchive();

        if (true !== $zip->open($path, \ZipArchive::RDONLY)) {
            throw ArchiveRefusedException::because('This file is not a ZIP that can be read.');
        }

        return new SiteArchive($zip, $this->limits);
    }

    /**
     * Writes the archive beside its destination, then puts it in its place: a failure leaves no half of a file.
     *
     * @throws \RuntimeException when it cannot be written
     */
    public function write(string $path, SiteExport $export): void
    {
        self::assertAvailable();

        $unfinished = $path.'.'.bin2hex(random_bytes(4)).'.part';
        $zip = new \ZipArchive();
        $done = false;

        try {
            if (true !== @$zip->open($unfinished, \ZipArchive::CREATE | \ZipArchive::EXCL)) {
                throw new \RuntimeException(\sprintf('Could not write to "%s".', $path));
            }

            $written = $zip->addFromString(SiteArchive::DOCUMENT, json_encode($export->document, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR));

            foreach ($export->files as $name => $source) {
                // Images and videos are compressed already: stored as they are, for the time it saves.
                $written = $written && @$zip->addFile($source, $name) && $zip->setCompressionName($name, \ZipArchive::CM_STORE);
            }

            // The files are read here, not when they are added.
            $done = $written && @$zip->close() && @rename($unfinished, $path);

            if (!$done) {
                throw new \RuntimeException(\sprintf('Could not write to "%s".', $path));
            }
        } finally {
            // An archive left open is written when the object goes, after the file is removed.
            if (!$done && '' !== $zip->filename) {
                @$zip->close();
            }

            if (is_file($unfinished)) {
                unlink($unfinished);
            }
        }
    }

    private static function assertAvailable(): void
    {
        if (!self::isAvailable()) {
            throw ArchiveRefusedException::because('This server cannot read or write a ZIP: the PHP extension "zip" is not installed. A JSON file, without the images, works without it.');
        }
    }
}

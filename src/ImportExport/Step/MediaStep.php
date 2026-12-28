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

namespace OpenStudio\CmsBundle\ImportExport\Step;

use OpenStudio\CmsBundle\ImportExport\Archive\FileRefusedException;
use OpenStudio\CmsBundle\ImportExport\Archive\ReceivedFiles;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchive;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\MediaEntry;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\Storage\ImportedMediaRows;
use OpenStudio\CmsBundle\Locale\TranslatableText;
use OpenStudio\CmsBundle\Media\Admin\CmsMediaWriter;
use OpenStudio\CmsBundle\Media\Admin\MediaRefusedException;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use OpenStudio\CmsBundle\Storage\Transactions;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Matches the images and videos of the file with the ones already here, and adds those the archive brings. One that is
 * here keeps the texts it has here.
 */
final readonly class MediaStep
{
    public function __construct(
        private MediaLibrary $library,
        private CmsMediaLibrary $cmsLibrary,
        private CmsMediaWriter $writer,
        private ImportedMediaRows $imported,
        private Transactions $transactions,
    ) {
    }

    /**
     * @return array<int, int> id here, by id in the file
     */
    public function map(SiteDocument $document, ImportReport $report, ReceivedFiles $files): array
    {
        $map = [];
        $missing = [];

        foreach ($document->mediaEntries() as $entry) {
            $named = $this->library->findByFileName($entry->fileName);
            $here = $this->sameContentHere($entry, $named, $files);

            if (null === $here && null !== $files->archive && null !== $entry->path && null !== $entry->sha256) {
                try {
                    $map[$entry->id] = $this->add($files->archive, $entry, $entry->path, $entry->sha256, $files);
                    $report->created('media');

                    continue;
                } catch (FileRefusedException|MediaRefusedException $exception) {
                    $report->warn('The image or video "%s" was left out: %s', $entry->fileName, TranslatableText::of($exception->refusal->message()));
                }
            }

            // The name alone, for a file that brings no content to compare.
            $here ??= $named?->id;

            if (null === $here) {
                $missing[] = $entry->fileName;

                continue;
            }

            $map[$entry->id] = $here;
            $report->skipped('media');
        }

        if ([] !== $missing) {
            $report->warn(
                'These images are not in the media library of this site, and the content pointing at them shows a broken image until others are chosen: %s',
                implode(', ', $missing),
            );
        }

        return $map;
    }

    /** Takes back the files written for rows that were rolled back. */
    public function discard(ReceivedFiles $files): void
    {
        (new Filesystem())->remove($files->mediaPaths());
    }

    private function sameContentHere(MediaEntry $entry, ?MediaRecord $named, ReceivedFiles $files): ?int
    {
        if (null === $entry->sha256) {
            return null;
        }

        $path = null === $named ? null : $this->library->pathOf($named);

        if (null !== $named && null !== $path && is_file($path) && $entry->sha256 === hash_file('sha256', $path)) {
            return $named->id;
        }

        $became = $this->imported->imageOf($entry->sha256);

        if (null !== $became && null !== $this->library->find($became)) {
            return $became;
        }

        return $files->pretendedImage($entry->sha256);
    }

    /**
     * @throws FileRefusedException
     * @throws MediaRefusedException
     */
    private function add(SiteArchive $archive, MediaEntry $entry, string $path, string $sha256, ReceivedFiles $files): int
    {
        $received = $archive->fetch(SiteArchive::MEDIA, $path, $sha256, $this->writer->maximumBytes());

        try {
            // In test mode, the class takes a file no request sent.
            $file = new UploadedFile($received, $entry->fileName, test: true);

            if ($files->simulated) {
                $this->writer->assertAccepted($file);

                return $files->pretendImage($sha256);
            }

            $image = $this->writer->receive($file, array_key_first($entry->texts) ?? $this->cmsLibrary->locale());
        } finally {
            // Moved once stored; left behind when refused or only checked.
            (new Filesystem())->remove($received);
        }

        $stored = $this->library->pathOf($image);

        if (null !== $stored) {
            $files->wroteMedia($stored);
        }

        foreach ($entry->texts as $locale => $texts) {
            $this->library->describe($image->id, $locale, $texts);
        }

        if ($entry->decorative && !$image->isVideo()) {
            $this->library->markDecorative($image->id, true);
        }

        $this->imported->remember($sha256, $image->id);
        // A conversion may run in this process: it waits for the row to be there for good.
        $this->transactions->afterCommit(fn () => $this->writer->convert($image));

        return $image->id;
    }
}

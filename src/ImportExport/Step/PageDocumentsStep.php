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
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\Locale\TranslatableText;
use OpenStudio\CmsBundle\Page\Document\PageDocumentWriter;
use OpenStudio\CmsBundle\Storage\Transactions;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The documents attached to a page the import creates or replaces: a replaced page has those of the file, and no other.
 */
final readonly class PageDocumentsStep
{
    public function __construct(
        private PageDocumentWriter $writer,
        private Transactions $transactions,
    ) {
    }

    /**
     * @param array<string, mixed> $page the page, as the file describes it
     */
    public function import(int $pageId, array $page, bool $replaced, ImportReport $report, ReceivedFiles $files): void
    {
        $documents = SiteDocument::documentsOf($page);

        if (null === $documents) {
            return;
        }

        if (null === $files->archive) {
            if ([] !== $documents) {
                $report->warn('Page "%s" has %d document(s) that a file without its archive does not bring: they were left out.', (string) ($page['uid'] ?? ''), \count($documents));
            }

            return;
        }

        if ($replaced) {
            $former = $this->writer->detachAll($pageId);
            $this->transactions->afterCommit(fn () => $this->writer->deleteFiles($former));
        }

        foreach ($documents as $document) {
            try {
                $received = $files->archive->fetch(SiteArchive::DOCUMENTS, $document->path, $document->sha256, \PHP_INT_MAX);
            } catch (FileRefusedException $exception) {
                $report->warn('The document "%s" of the page "%s" was left out: %s', $document->name, (string) ($page['uid'] ?? ''), TranslatableText::of($exception->refusal->message()));

                continue;
            }

            try {
                // In test mode, the class takes a file no request sent.
                $file = new UploadedFile($received, $document->name, test: true);
                $refusal = $this->writer->refusalOf($file);

                if (null !== $refusal) {
                    $report->warn('The document "%s" of the page "%s" was left out: %s', $document->name, (string) ($page['uid'] ?? ''), TranslatableText::of($refusal->message()));

                    continue;
                }

                if (!$files->simulated) {
                    $files->wroteDocument($this->writer->receive($pageId, $file, $document->position, $document->texts)->file);
                }
            } finally {
                (new Filesystem())->remove($received);
            }

            $replaced ? $report->replaced('documents') : $report->created('documents');
        }
    }

    /** Takes back the files written for rows that were rolled back. */
    public function discard(ReceivedFiles $files): void
    {
        $this->writer->deleteFiles($files->documentNames());
    }
}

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

namespace OpenStudio\CmsBundle\Page\Document;

use OpenStudio\CmsBundle\Page\PageInvalidator;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Storage\Transactions;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Every write to the files of a page: the row and the file on disk go
 * together, and the page is told it changed.
 */
final readonly class PageDocumentWriter
{
    /** Characters of `original_name`. */
    private const int ORIGINAL_NAME_MAX_LENGTH = 255;

    public function __construct(
        private PageDocuments $documents,
        private PageRows $pages,
        private Transactions $transactions,
        private PageDocumentStorage $storage,
        private PageInvalidator $invalidator,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Attaches the files to the page, each on its own, after the documents it
     * has, in the order they were sent. A file of another format, too large or
     * broken on the way is refused and the others are attached.
     *
     * @param list<UploadedFile> $files
     */
    public function add(int $pageId, array $files): PageDocumentUpload
    {
        $this->assertPageExists($pageId);

        $stored = [];
        $refused = [];
        $position = $this->lastPosition($pageId);

        foreach ($files as $file) {
            $refusal = $this->refusalOf($file);

            if (null === $refusal) {
                try {
                    $stored[] = $this->attach($pageId, $file, ++$position);

                    continue;
                } catch (FileException) {
                    --$position;
                    $refusal = PageDocumentRefusal::Failed;
                }
            }

            $refused[] = ['name' => $file->getClientOriginalName(), 'reason' => $refusal];
        }

        if ([] !== $stored) {
            $this->invalidator->contentChanged($pageId);
        }

        return new PageDocumentUpload($stored, $refused);
    }

    /**
     * What the document is called, and what it holds, in one language. An
     * empty text is no text: the theme then names the file.
     */
    public function describe(int $documentId, string $locale, ?string $title, ?string $description): void
    {
        $document = $this->document($documentId);

        $this->documents->describe($documentId, $locale, new PageDocumentText($this->textOrNull($title), $this->textOrNull($description)));

        $this->invalidator->contentChanged($document->pageId);
    }

    /**
     * Puts the documents of the page in the order given. The documents left
     * out keep their order, after them.
     *
     * @param list<int> $documentIds
     *
     * @throws \InvalidArgumentException when an id is not a document of the page
     */
    public function reorder(int $pageId, array $documentIds): void
    {
        $current = array_map(static fn (StoredPageDocument $document): int => $document->id, $this->documents->ofPage($pageId));

        $ordered = array_values(array_unique(array_map('intval', $documentIds)));
        $foreign = array_diff($ordered, $current);

        if ([] !== $foreign) {
            throw new \InvalidArgumentException(\sprintf('Not documents of the page #%d: %s.', $pageId, implode(', ', $foreign)));
        }

        $order = [...$ordered, ...array_values(array_diff($current, $ordered))];
        $positions = [];

        foreach ($order as $index => $documentId) {
            $positions[$documentId] = $index + 1;
        }

        $this->transactions->run(fn () => $this->documents->reposition($positions));

        $this->invalidator->contentChanged($pageId);
    }

    /**
     * Deletes the document and its file. The file goes once the row is gone:
     * a row left without its file would be offered to visitors and answer 404.
     * A file that cannot be removed is logged, the document being gone.
     */
    public function delete(int $documentId): void
    {
        $document = $this->document($documentId);

        $this->documents->delete($documentId);

        // Before the file: the row is gone, so is the document, whatever the
        // disk answers next.
        $this->invalidator->contentChanged($document->pageId);
        $this->deleteFiles([$document->file]);
    }

    /**
     * Gives the copy of a page a copy of each document of the page, file
     * included: a row owns its file, so deleting a document of one page never
     * takes the file of the other. A document whose file is gone is not
     * copied, there is nothing to offer.
     *
     * Runs inside the transaction of the copy, on the connection the storage
     * shares. The files copied before a failure here are removed; a rollback
     * of the caller after this returns leaves its copies on disk, which is why
     * the copy calls this last.
     */
    public function copyAll(int $fromPageId, int $toPageId): void
    {
        $copiedFiles = [];

        try {
            foreach ($this->documents->ofPage($fromPageId) as $document) {
                if (!$this->storage->exists($document->file)) {
                    continue;
                }

                $file = $this->storage->copy($document->file);
                $copiedFiles[] = $file;

                $this->documents->add($toPageId, $file, $document->originalName, $document->mimeType, $document->size, $document->position, $document->texts);
            }
        } catch (\Throwable $throwable) {
            foreach ($copiedFiles as $file) {
                $this->storage->delete($file);
            }

            throw $throwable;
        }
    }

    /**
     * The stored files of the documents of a page, read before the page is
     * deleted for good: its rows go with it, the foreign key cascades.
     *
     * @return list<string>
     */
    public function filesOf(int $pageId): array
    {
        return array_map(static fn (StoredPageDocument $document): string => $document->file, $this->documents->ofPage($pageId));
    }

    /**
     * Removes stored files from the disk, once the rows that named them are
     * gone for good.
     *
     * @param list<string> $files
     */
    public function deleteFiles(array $files): void
    {
        foreach ($files as $file) {
            // The rows are gone for good already: a file that stays is an orphan
            // to clean, not a reason to fail, nor to stop at the first one.
            try {
                $this->storage->delete($file);
            } catch (\Throwable $throwable) {
                $this->logger->error('Thelia CMS: the file of a deleted page document was not removed: {file} ({reason})', [
                    'file' => $file,
                    'reason' => $throwable->getMessage(),
                ]);
            }
        }
    }

    /**
     * Attaches a file `refusalOf()` lets through at the place given, with its texts, for a caller that writes the page as
     * well: the screens that show the page are its to refresh.
     *
     * @param array<string, PageDocumentText> $texts by locale
     */
    public function receive(int $pageId, UploadedFile $file, int $position, array $texts): StoredPageDocument
    {
        return $this->attach($pageId, $file, $position, $texts);
    }

    /**
     * Deletes the rows of the documents of the page, not their files, which are given back: they go with `deleteFiles()`
     * once the rows are gone for good.
     *
     * @return list<string>
     */
    public function detachAll(int $pageId): array
    {
        $files = [];

        foreach ($this->documents->ofPage($pageId) as $document) {
            $this->documents->delete($document->id);
            $files[] = $document->file;
        }

        return $files;
    }

    /** Why a file cannot be attached to a page, null when it can. */
    public function refusalOf(UploadedFile $file): ?PageDocumentRefusal
    {
        if (!$file->isValid()) {
            return \in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)
                ? PageDocumentRefusal::TooLarge
                : PageDocumentRefusal::Failed;
        }

        $leadingBytes = (string) @file_get_contents($file->getPathname(), length: 8);

        return PageDocumentFormat::accepts(PageDocumentFormat::extensionOf($file->getClientOriginalName()), $file->getMimeType(), $leadingBytes)
            ? null
            : PageDocumentRefusal::Format;
    }

    /**
     * @param array<string, PageDocumentText> $texts by locale
     */
    private function attach(int $pageId, UploadedFile $file, int $position, array $texts = []): StoredPageDocument
    {
        $extension = PageDocumentFormat::extensionOf($file->getClientOriginalName());
        // Read before the move: the uploaded file is gone from its temporary
        // place afterwards.
        $mimeType = (string) $file->getMimeType();
        $name = $this->storage->nameFor($file->getClientOriginalName(), $extension);

        $this->storage->store($file, $name);

        $originalName = mb_substr($file->getClientOriginalName(), 0, self::ORIGINAL_NAME_MAX_LENGTH);
        $size = (int) filesize($this->storage->path($name));

        try {
            $id = $this->documents->add($pageId, $name, $originalName, $mimeType, $size, $position, $texts);
        } catch (\Throwable $throwable) {
            $this->storage->delete($name);

            throw $throwable;
        }

        return new StoredPageDocument($id, $pageId, $name, $originalName, $mimeType, $size, $position, $texts);
    }

    private function lastPosition(int $pageId): int
    {
        return array_reduce(
            $this->documents->ofPage($pageId),
            static fn (int $last, StoredPageDocument $document): int => max($last, $document->position),
            0,
        );
    }

    private function document(int $documentId): StoredPageDocument
    {
        return $this->documents->find($documentId)
            ?? throw new \InvalidArgumentException(\sprintf('No page document #%d.', $documentId));
    }

    private function assertPageExists(int $pageId): void
    {
        if (null === $this->pages->find($pageId)) {
            throw new \InvalidArgumentException(\sprintf('No CMS page #%d.', $pageId));
        }
    }

    private function textOrNull(?string $text): ?string
    {
        $text = null === $text ? '' : trim($text);

        return '' === $text ? null : $text;
    }
}

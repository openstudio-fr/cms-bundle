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

namespace TheliaCMS\Page\Document;

use OpenStudio\CmsBundle\Page\Document\PageDocument;
use OpenStudio\CmsBundle\Page\Document\PageDocumentFormat;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use Propel\Runtime\ActiveQuery\Criteria;
use TheliaCMS\Model\CmsPageQuery;

/**
 * The files of a page as a theme lists them: in the order the editor set,
 * with what was written of them in the language of the page.
 */
final readonly class PageDocumentRepository
{
    public function __construct(
        private PageDocuments $documents,
    ) {
    }

    /**
     * @return list<PageDocument>
     */
    public function forPage(int $pageId, string $locale): array
    {
        $list = [];

        foreach ($this->documents->ofPage($pageId) as $document) {
            $text = $document->textIn($locale);
            $title = trim((string) $text->title);
            $description = trim((string) $text->description);

            $list[] = new PageDocument(
                id: $document->id,
                title: '' !== $title ? $title : $this->nameOf($document->originalName),
                description: '' !== $description ? $description : null,
                file: $document->file,
                originalName: $document->originalName,
                extension: PageDocumentFormat::extensionOf($document->file),
                mimeType: $document->mimeType,
                size: $document->size,
            );
        }

        return $list;
    }

    /**
     * The document a download address names, or null when the address does
     * not name one: no such row, a stored name that is not the row's, or a
     * page in the trash.
     *
     * The page being online is not asked: the back office links a file of a
     * draft, and the stored name carries eight random digits. The title is
     * the name of the file: no language is read here.
     */
    public function findForDownload(int $documentId, string $file): ?PageDocument
    {
        $document = $this->documents->find($documentId);

        if (null === $document || $document->file !== $file || !$this->pageIsLive($document->pageId)) {
            return null;
        }

        return new PageDocument(
            id: $document->id,
            title: $this->nameOf($document->originalName),
            description: null,
            file: $file,
            originalName: $document->originalName,
            extension: PageDocumentFormat::extensionOf($file),
            mimeType: $document->mimeType,
            size: $document->size,
        );
    }

    /**
     * Whether the document is one of the page: one document read, whatever the page holds.
     */
    public function belongsToPage(int $documentId, int $pageId): bool
    {
        return $pageId === $this->documents->find($documentId)?->pageId;
    }

    /**
     * The page the document is attached to, null when there is no such row.
     */
    public function pageIdOf(int $documentId): ?int
    {
        return $this->documents->find($documentId)?->pageId;
    }

    /**
     * Whether the page exists and is out of the trash.
     */
    public function pageIsLive(int $pageId): bool
    {
        return CmsPageQuery::create()
            ->filterById($pageId)
            ->filterByDeletedAt(null, Criteria::ISNULL)
            ->exists();
    }

    private function nameOf(string $originalName): string
    {
        $bareName = pathinfo($originalName, \PATHINFO_FILENAME);

        return '' !== $bareName ? $bareName : $originalName;
    }
}

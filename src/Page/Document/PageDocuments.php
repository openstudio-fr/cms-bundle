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

/**
 * The storage of the files of the pages: the rows of `cms_page_document` and
 * of its translations. The file on disk is not its business (PageDocumentWriter
 * writes both). Every write goes through the connection the host shares, so it
 * joins the unit of work in progress (Storage\Transactions).
 *
 * Text is stored as it is given, four-byte characters included; an adapter
 * that cannot store them encodes and decodes them itself. A write stamps the
 * dates of the row from the clock of the core (Storage\StoredTime).
 */
interface PageDocuments
{
    /**
     * The documents of the page, in their order: position, then id.
     *
     * @return list<StoredPageDocument>
     */
    public function ofPage(int $pageId): array;

    public function find(int $documentId): ?StoredPageDocument;

    /**
     * Stores a new document, with its texts by locale, and gives its id. The
     * stored name is unique.
     *
     * @param array<string, PageDocumentText> $texts
     */
    public function add(int $pageId, string $file, string $originalName, string $mimeType, int $size, int $position, array $texts = []): int;

    /**
     * Writes the texts of the document in one language, replacing those
     * written before in it. An unknown document is left as it is: no text is
     * stored without its document.
     */
    public function describe(int $documentId, string $locale, PageDocumentText $text): void;

    /**
     * Gives each document its position. A document whose position changes
     * gets a new modification date; the others keep theirs.
     *
     * @param array<int, int> $positions position by document id
     */
    public function reposition(array $positions): void;

    /**
     * Deletes the document and its texts. An unknown one is no error.
     */
    public function delete(int $documentId): void;
}

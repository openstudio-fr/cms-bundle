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
 * A file of a page as the storage keeps it: its row, and its texts in each
 * language they were written in.
 */
final readonly class StoredPageDocument
{
    /**
     * @param array<string, PageDocumentText> $texts by locale
     */
    public function __construct(
        public int $id,
        public int $pageId,
        public string $file,
        public string $originalName,
        public string $mimeType,
        public int $size,
        public int $position,
        public array $texts = [],
    ) {
    }

    /** The texts in the language, two nulls when none were written in it. */
    public function textIn(string $locale): PageDocumentText
    {
        return $this->texts[$locale] ?? new PageDocumentText();
    }
}

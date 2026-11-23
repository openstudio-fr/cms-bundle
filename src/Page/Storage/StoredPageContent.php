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

namespace OpenStudio\CmsBundle\Page\Storage;

/**
 * A row of `cms_page_content`, one per page and language: the draft and the published snapshot, as the table keeps
 * them. Dates are `DateTimeImmutable` in the time zone of PHP (Storage\StoredTime).
 */
final readonly class StoredPageContent
{
    public function __construct(
        public int $id,
        public int $pageId,
        public string $locale,
        public ?string $draftDocument,
        public ?string $draftHtml,
        public ?string $publishedDocument,
        public ?string $publishedHtml,
        public ?\DateTimeImmutable $publishedAt,
        public ?int $draftUpdatedBy,
        public int $draftVersion,
        public ?string $draftProvenance,
        public ?string $publishedProvenance,
        public ?string $translatedFrom,
        public ?string $sourceFingerprint,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }

    /** Whether a visitor can be served this language: a publication date and a published HTML. */
    public function isPublished(): bool
    {
        return null !== $this->publishedAt && null !== $this->publishedHtml;
    }
}

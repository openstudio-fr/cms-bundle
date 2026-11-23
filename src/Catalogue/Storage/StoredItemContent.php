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

namespace OpenStudio\CmsBundle\Catalogue\Storage;

/**
 * The document of a catalogue item in one language, as `cms_item_content` holds it: a draft, and what is online.
 * The strings are the ones stored, never decoded.
 */
final readonly class StoredItemContent
{
    public function __construct(
        public int $id,
        public string $itemType,
        public int $itemId,
        public string $locale,
        public ?string $draftDocument,
        public ?string $draftHtml,
        public ?string $draftProvenance,
        public ?int $draftUpdatedBy,
        public int $draftVersion,
        public ?string $publishedDocument,
        public ?string $publishedHtml,
        public ?string $publishedProvenance,
        public ?\DateTimeImmutable $publishedAt,
        public ?string $translatedFrom,
        public ?string $sourceFingerprint,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }
}

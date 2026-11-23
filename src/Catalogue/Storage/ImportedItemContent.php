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
 * What an import writes of the document of an item in one language: the draft, what is online, and the date of the
 * last update the file carries.
 */
final readonly class ImportedItemContent
{
    public function __construct(
        public ?string $draftDocument,
        public ?string $draftHtml,
        public ?string $draftProvenance,
        public ?string $publishedDocument,
        public ?string $publishedHtml,
        public ?string $publishedProvenance,
        public ?\DateTimeInterface $publishedAt,
        public \DateTimeInterface $updatedAt,
    ) {
    }
}

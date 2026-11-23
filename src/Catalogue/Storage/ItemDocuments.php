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
 * The two documents of a catalogue item in one language, draft and published, and nothing else: what the code
 * that looks for the components a document names reads, without the HTML.
 */
final readonly class ItemDocuments
{
    public function __construct(
        public string $itemType,
        public int $itemId,
        public string $locale,
        public ?string $draftDocument,
        public ?string $publishedDocument,
    ) {
    }
}

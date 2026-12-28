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

namespace OpenStudio\CmsBundle\ImportExport;

use OpenStudio\CmsBundle\Page\Document\PageDocumentText;

/**
 * A document attached to a page of a file.
 */
final readonly class DocumentEntry
{
    /**
     * @param array<string, PageDocumentText> $texts by locale
     */
    public function __construct(
        public string $name,
        public string $path,
        public string $sha256,
        public int $position,
        public array $texts = [],
    ) {
    }
}

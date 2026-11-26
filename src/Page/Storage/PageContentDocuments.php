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
 * The two documents of a page in a language, as the report that looks inside them reads them: the draft and what is
 * online, a null for a side that holds none.
 */
final readonly class PageContentDocuments
{
    public function __construct(
        public int $pageId,
        public string $locale,
        public ?string $draftDocument,
        public ?string $publishedDocument,
    ) {
    }
}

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
 * What was written of a file of a page in one language. Null is no text: a
 * language with no row reads as two nulls, never as the text of another one.
 */
final readonly class PageDocumentText
{
    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
    ) {
    }
}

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
 * What the content of a page is created with in one language: a draft and what it follows. Nothing is online yet, the
 * version of the draft starts at 0, and the dates are stamped by the repository from the clock of the core.
 */
final readonly class NewPageContent
{
    public function __construct(
        public int $pageId,
        public string $locale,
        public ?string $draftDocument = null,
        public ?string $draftHtml = null,
        public ?string $draftProvenance = null,
        public ?int $draftUpdatedBy = null,
        public ?string $translatedFrom = null,
        public ?string $sourceFingerprint = null,
    ) {
    }
}

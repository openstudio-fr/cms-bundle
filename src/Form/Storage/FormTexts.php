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

namespace OpenStudio\CmsBundle\Form\Storage;

/**
 * The texts of a form in one language, as the table of translations holds them: a column written as
 * null reads as null, never as an empty text.
 */
final readonly class FormTexts
{
    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
        public ?string $submitLabel = null,
        public ?string $successMessage = null,
        public ?string $legalNotice = null,
        public ?string $receiptSubject = null,
        public ?string $receiptBody = null,
    ) {
    }
}

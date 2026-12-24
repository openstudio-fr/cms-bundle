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
 * The values a catalogue item holds for the fields of its page template, seen from one language: the ones of the draft
 * and the ones that went online, each as two JSON objects by field code, the values shared by the languages and the ones
 * of the language. Null when empty.
 */
final readonly class StoredItemFields
{
    public function __construct(
        public ?string $draftFields = null,
        public ?string $draftTranslatedFields = null,
        public ?string $fields = null,
        public ?string $translatedFields = null,
    ) {
    }
}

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
 * A translated row of a live page with what the language it was written from holds now: the draft document and the
 * header texts of that language. The fingerprint is what the translation was written against.
 */
final readonly class TranslatedPageContent
{
    /** The texts of the header read in the source language, in the order the header tells them. */
    public const array HEADER = ['title', 'chapo', 'description', 'og_title', 'og_description'];

    /**
     * @param array<string, string|null> $sourceHeader the texts of the header in the source language, by column: null for a missing one
     */
    public function __construct(
        public int $pageId,
        public string $locale,
        public string $translatedFrom,
        public string $sourceFingerprint,
        public string $sourceDraft,
        public array $sourceHeader,
    ) {
    }
}

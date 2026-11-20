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

namespace OpenStudio\CmsBundle\Media\Library;

/**
 * An image or a video of the media library, as stored: its file, what was read
 * from the file at intake, and its texts per language.
 */
final readonly class MediaRecord
{
    /** The types a record is a video of: stored and served as sent, never decoded. */
    public const array VIDEO_TYPES = ['video/mp4', 'video/quicktime', 'video/webm'];

    /**
     * @param ?string                   $fileName the stored name, null for a record with no file
     * @param ?int                      $weight   the size of the file in bytes
     * @param array<string, MediaTexts> $texts    by locale; a language with nothing written is absent
     */
    public function __construct(
        public int $id,
        public ?string $fileName,
        public ?string $mimeType,
        public ?int $width,
        public ?int $height,
        public ?int $weight,
        public bool $decorative,
        public array $texts,
    ) {
    }

    public function isVideo(): bool
    {
        return \in_array($this->mimeType, self::VIDEO_TYPES, true);
    }

    public function isSvg(): bool
    {
        return 'image/svg+xml' === $this->mimeType;
    }

    /** The texts in this language; no other language stands in for it. */
    public function textsIn(string $locale): MediaTexts
    {
        return $this->texts[$locale] ?? new MediaTexts();
    }

    /** The extension the file is stored under, read from its name. */
    public function extension(): ?string
    {
        if (null === $this->fileName) {
            return null;
        }

        $extension = pathinfo($this->fileName, \PATHINFO_EXTENSION);

        return '' === $extension ? null : strtolower($extension);
    }
}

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

namespace OpenStudio\CmsBundle\Symfony\Media;

use OpenStudio\CmsBundle\Media\Library\UnsupportedMediaException;

/**
 * The type of a file, read from its content with fileinfo, never from its
 * name, and the extension the library stores it under.
 */
final readonly class MediaFileType
{
    /** What fileinfo answers for a type under another name than the one the library uses. */
    private const array ALIASES = [
        'image/x-ms-bmp' => 'image/bmp',
        'image/x-bmp' => 'image/bmp',
        'image/svg' => 'image/svg+xml',
    ];

    /** The types the library accepts, with the extension each is stored under. */
    private const array EXTENSIONS = [
        'image/bmp' => 'bmp',
        'image/gif' => 'gif',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/svg+xml' => 'svg',
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/webm' => 'webm',
    ];

    /**
     * @throws UnsupportedMediaException when the content is of a type the library does not accept
     */
    public function of(string $path): string
    {
        $type = (new \finfo(\FILEINFO_MIME_TYPE))->file($path);

        if (false === $type) {
            throw new UnsupportedMediaException('The type of the file cannot be read.');
        }

        $type = self::ALIASES[$type] ?? $type;

        if (!isset(self::EXTENSIONS[$type])) {
            throw new UnsupportedMediaException(\sprintf('The type "%s" is not accepted by the media library.', $type));
        }

        return $type;
    }

    public function extensionOf(string $type): string
    {
        return self::EXTENSIONS[$type] ?? throw new \InvalidArgumentException(\sprintf('No extension for "%s".', $type));
    }
}

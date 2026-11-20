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
 * The addresses a page points at a record by, the same in every host: an
 * image at `/image-library/{id}/{region}/{size}/{rotation}/{quality}.{format}`,
 * a video at `/video-library/{id}.mp4`. The contents of the pages keep these
 * addresses, which is why no adapter may serve others.
 */
final class MediaAddresses
{
    /**
     * The whole file, at its own size. A drawing is served as stored, under
     * `.svg`; a raster in its stored format unless another is asked. Null for
     * a record with no file, a video included.
     */
    public static function of(MediaRecord $record, ?string $format = null): ?string
    {
        if (null === $record->fileName) {
            return null;
        }

        if ($record->isVideo()) {
            return self::video($record->id);
        }

        $extension = $record->extension();

        if (null === $extension) {
            return null;
        }

        return self::image($record->id, $record->isSvg() ? 'svg' : ($format ?? $extension));
    }

    public static function image(int $id, string $format, string $region = 'full', string $size = 'max', string $rotation = '0', string $quality = 'default'): string
    {
        return \sprintf('/image-library/%d/%s/%s/%s/%s.%s', $id, $region, $size, $rotation, $quality, $format);
    }

    public static function video(int $id): string
    {
        return \sprintf('/video-library/%d.mp4', $id);
    }
}

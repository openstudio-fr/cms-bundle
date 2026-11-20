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

namespace OpenStudio\CmsBundle\Media;

use OpenStudio\CmsBundle\Media\Library\MediaRecord;

/**
 * What a record of the media library holds. The library stores a video next to
 * the images, told apart by its type: a video is the types the library lists as
 * such, anything else is an image, an unknown type included (records stored
 * before the type was recorded).
 */
enum MediaKind: string
{
    case Image = 'image';
    case Video = 'video';

    public static function of(MediaRecord $record): self
    {
        return $record->isVideo() ? self::Video : self::Image;
    }
}

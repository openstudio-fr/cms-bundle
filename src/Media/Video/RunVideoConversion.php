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

namespace OpenStudio\CmsBundle\Media\Video;

/**
 * The message a Symfony host with Messenger routes: converts the video of one
 * `cms_video_conversion` row. Only the id travels, the file and its state are
 * read when the message is handled.
 */
final readonly class RunVideoConversion
{
    public function __construct(public int $conversionId)
    {
    }
}

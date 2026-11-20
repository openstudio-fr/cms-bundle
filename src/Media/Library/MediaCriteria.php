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
 * What a set of records is narrowed to. A criterion left null narrows nothing;
 * the ones given must all hold.
 */
final readonly class MediaCriteria
{
    /**
     * @param ?bool   $video         only the videos (true) or only the images (false)
     * @param ?bool   $decorative    only the decorative images (true) or only the others (false)
     * @param ?string $text          found in a title, an alternative text or a caption, in any language, whatever the case
     * @param ?string $undescribedIn a locale: only the images that say nothing in it, neither decorative nor with a non-blank alternative text there; a video is never among them
     */
    public function __construct(
        public ?bool $video = null,
        public ?bool $decorative = null,
        public ?string $text = null,
        public ?string $undescribedIn = null,
    ) {
    }
}

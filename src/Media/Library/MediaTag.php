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
 * A tag of the media library: a title per language and a colour. Two tags may
 * bear the same title.
 */
final readonly class MediaTag
{
    /**
     * @param array<string, string> $titles by locale
     */
    public function __construct(
        public int $id,
        public array $titles,
        public ?string $colour,
    ) {
    }
}

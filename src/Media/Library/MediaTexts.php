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
 * What an image says in one language: its title, the alternative text a page
 * draws it with, and its caption. Null when nothing was written.
 */
final readonly class MediaTexts
{
    public function __construct(
        public ?string $title = null,
        public ?string $alt = null,
        public ?string $caption = null,
    ) {
    }
}

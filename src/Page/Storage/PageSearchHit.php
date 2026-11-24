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
 * One answer of the search: the page, its title in the language (empty when it has none) and the stored text.
 */
final readonly class PageSearchHit
{
    public function __construct(
        public int $pageId,
        public string $title,
        public string $content,
    ) {
    }
}

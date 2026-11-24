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
 * Where a page stands in the tree: under which parent, at which position among the pages of that parent.
 */
final readonly class PagePlace
{
    public function __construct(
        public int $pageId,
        public int $parent,
        public int $position,
    ) {
    }
}

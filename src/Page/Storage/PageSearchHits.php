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
 * A slice of the answers of the search, and how many answers there are in all.
 */
final readonly class PageSearchHits
{
    /**
     * @param list<PageSearchHit> $hits
     */
    public function __construct(
        public int $total,
        public array $hits,
    ) {
    }
}

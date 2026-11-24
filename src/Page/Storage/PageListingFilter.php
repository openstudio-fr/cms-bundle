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
 * What a public list asks of the pages. Each criterion left null is no criterion.
 */
final readonly class PageListingFilter
{
    /**
     * @param list<int>|null $ids           only these pages (an empty list reads none)
     * @param string|null    $titleContains a part of the title in the language asked, taken literally (`%` and `_` are
     *                                      characters), the case the column compares in
     * @param int|null       $excludingId   leaves this page out
     */
    public function __construct(
        public ?string $pageType = null,
        public ?int $tagId = null,
        public ?array $ids = null,
        public ?string $titleContains = null,
        public ?int $excludingId = null,
    ) {
    }
}

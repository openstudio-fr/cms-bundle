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

namespace OpenStudio\CmsBundle\Page;

use OpenStudio\CmsBundle\Page\Storage\PageRows;

/**
 * The pages under a page at any depth, binned ones included: the one place that walks the tree downwards.
 * One statement per level, the last one finding nobody.
 */
final readonly class PageDescendants
{
    public function __construct(
        private PageRows $pages,
    ) {
    }

    /**
     * @return array<int, int> the ids of the pages under this one, each as key and as value
     */
    public function of(int $pageId): array
    {
        $found = [];
        $frontier = [$pageId];

        while ([] !== $frontier) {
            $children = $this->pages->childrenOf($frontier);
            $frontier = [];

            foreach ($children as $childId) {
                if (isset($found[$childId])) {
                    continue;
                }

                $found[$childId] = $childId;
                $frontier[] = $childId;
            }
        }

        return $found;
    }
}

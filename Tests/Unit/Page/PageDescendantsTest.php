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

namespace OpenStudio\CmsBundle\Tests\Unit\Page;

use OpenStudio\CmsBundle\Page\PageDescendants;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageRows;
use PHPUnit\Framework\TestCase;

final class PageDescendantsTest extends TestCase
{
    public function testThePagesUnderAPageAtAnyDepthBinnedOnesIncludedAndNoOtherPage(): void
    {
        $pages = new InMemoryPageRows();
        $top = $pages->store();
        $child = $pages->store(['parent' => $top]);
        $grandchild = $pages->store(['parent' => $child]);
        $binned = $pages->store(['parent' => $grandchild, 'deleted_at' => '2026-01-01 10:00:00']);
        $sibling = $pages->store(['parent' => $top]);
        $elsewhere = $pages->store();
        $pages->store(['parent' => $elsewhere]);

        $found = (new PageDescendants($pages))->of($top);

        self::assertSame([$child, $sibling, $grandchild, $binned], array_values($found));
        self::assertSame(array_keys($found), array_values($found), 'Each id is its own key, to be looked up.');
        self::assertSame([], (new PageDescendants($pages))->of($binned), 'A leaf has none.');
    }
}

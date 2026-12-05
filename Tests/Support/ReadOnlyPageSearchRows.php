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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;

/** A search a test answers by hand: the rows are never written. */
abstract class ReadOnlyPageSearchRows implements PageSearchRows
{
    public function index(int $pageId, string $locale, string $text): void
    {
        throw new \LogicException('Not written by this test.');
    }

    public function remove(int $pageId): void
    {
        throw new \LogicException('Not written by this test.');
    }

    public function textOf(int $pageId, string $locale): ?string
    {
        return null;
    }
}

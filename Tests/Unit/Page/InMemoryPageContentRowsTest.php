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

namespace TheliaCMS\Tests\Unit\Page;

use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use PHPUnit\Framework\TestCase;
use TheliaCMS\Tests\Contract\Page\PageContentRowsContract;
use TheliaCMS\Tests\Support\InMemoryPageContentRows;
use TheliaCMS\Tests\Support\InMemoryPageRows;

final class InMemoryPageContentRowsTest extends TestCase
{
    use PageContentRowsContract;

    private InMemoryPageRows $pages;

    private InMemoryPageContentRows $rows;

    protected function setUp(): void
    {
        $this->pages = new InMemoryPageRows();
        $this->rows = new InMemoryPageContentRows($this->pages);
    }

    protected function contentRows(): PageContentRows
    {
        return $this->rows;
    }

    protected function storePage(array $columns = []): int
    {
        return $this->pages->store($columns);
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $this->rows->store($pageId, $locale, $columns);
    }
}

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

use OpenStudio\CmsBundle\Page\Storage\PageListRows;
use OpenStudio\CmsBundle\Page\Storage\PagePlace;
use PHPUnit\Framework\TestCase;
use TheliaCMS\Tests\Contract\Page\PageListRowsContract;
use TheliaCMS\Tests\Support\InMemoryPageContentRows;
use TheliaCMS\Tests\Support\InMemoryPageListRows;
use TheliaCMS\Tests\Support\InMemoryPageRows;

final class InMemoryPageListRowsTest extends TestCase
{
    use PageListRowsContract;

    private InMemoryPageRows $rows;

    private InMemoryPageContentRows $contents;

    private int $lastTag = 0;

    protected function setUp(): void
    {
        $this->rows = new InMemoryPageRows();
        $this->contents = new InMemoryPageContentRows($this->rows);
    }

    protected function pageListRows(): PageListRows
    {
        return new InMemoryPageListRows($this->rows, $this->contents);
    }

    protected function storePage(array $columns = []): int
    {
        return $this->rows->store($columns);
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $this->rows->storeTexts($pageId, $locale, $columns);
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $this->contents->store($pageId, $locale, $columns);
    }

    protected function aTag(): int
    {
        return ++$this->lastTag;
    }

    protected function moveUnder(int $pageId, int $parent): void
    {
        $this->rows->arrange([new PagePlace($pageId, $parent, 0)], null);
    }
}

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

use OpenStudio\CmsBundle\Page\Storage\PageListRows;
use OpenStudio\CmsBundle\Page\Storage\PagePlace;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageListRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageContentRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageListRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageRows;
use PHPUnit\Framework\TestCase;

final class InMemoryPageListRowsTest extends TestCase
{
    use PageListRowsContract;

    private InMemoryPageRows $rows;

    private InMemoryPageContentRows $contents;

    private InMemoryPageListRows $listing;

    private int $lastTag = 0;

    private int $lastAuthor = 0;

    protected function setUp(): void
    {
        $this->rows = new InMemoryPageRows();
        $this->contents = new InMemoryPageContentRows($this->rows);
        $this->listing = new InMemoryPageListRows($this->rows, $this->contents);
    }

    protected function pageListRows(): PageListRows
    {
        return $this->listing;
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

    protected function anAuthor(string $name): int
    {
        $this->listing->withAccount(++$this->lastAuthor, $name);

        return $this->lastAuthor;
    }

    protected function moveUnder(int $pageId, int $parent): void
    {
        $this->rows->arrange([new PagePlace($pageId, $parent, 0)], null);
    }
}

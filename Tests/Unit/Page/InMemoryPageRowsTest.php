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

use OpenStudio\CmsBundle\Page\Storage\PageRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use TheliaCMS\Tests\Contract\Page\PageListingContract;
use TheliaCMS\Tests\Contract\Page\PageRowsContract;
use TheliaCMS\Tests\Contract\Page\PageWritesContract;
use TheliaCMS\Tests\Support\InMemoryPageContentRows;
use TheliaCMS\Tests\Support\InMemoryPageRows;

final class InMemoryPageRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use PageListingContract;
    use PageRowsContract;
    use PageWritesContract;

    private InMemoryPageRows $rows;

    private InMemoryPageContentRows $contents;

    private int $lastTag = 0;

    protected function setUp(): void
    {
        $this->rows = new InMemoryPageRows();
        $this->contents = new InMemoryPageContentRows($this->rows);
    }

    protected function pageRows(): PageRows
    {
        return $this->rows;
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
}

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

use OpenStudio\CmsBundle\Page\Storage\PageRevisionRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageRevisionRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageRevisionRows;

final class InMemoryPageRevisionRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use PageRevisionRowsContract;

    private InMemoryPageRevisionRows $rows;

    private int $lastPage = 0;

    protected function setUp(): void
    {
        $this->rows = new InMemoryPageRevisionRows();
    }

    protected function revisionRows(): PageRevisionRows
    {
        return $this->rows;
    }

    protected function aPage(): int
    {
        return ++$this->lastPage;
    }

    protected function storedRevisionDates(int $id): array
    {
        return $this->rows->dates($id);
    }

    protected function storedRevisionAuthor(int $id): ?int
    {
        return $this->rows->author($id);
    }
}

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

namespace OpenStudio\CmsBundle\Tests\Unit\Catalogue;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemRevisionRows;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\ItemRevisionRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryItemRevisionRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class InMemoryItemRevisionRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use ItemRevisionRowsContract;

    private InMemoryItemRevisionRows $rows;

    private int $lastItem = 0;

    protected function setUp(): void
    {
        $this->rows = new InMemoryItemRevisionRows();
    }

    protected function revisionRows(): ItemRevisionRows
    {
        return $this->rows;
    }

    protected function anItem(): int
    {
        return ++$this->lastItem;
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

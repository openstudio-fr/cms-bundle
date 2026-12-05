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

use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\ItemContentRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryItemContentRows;

final class InMemoryItemContentRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use ItemContentRowsContract;

    private InMemoryItemContentRows $rows;

    protected function setUp(): void
    {
        $this->rows = new InMemoryItemContentRows();
    }

    protected function contentRows(): ItemContentRows
    {
        return $this->rows;
    }

    protected function storedDates(ContentKey $key): ?array
    {
        return $this->rows->dates($key);
    }

    protected function storedRowCount(string $itemType, int $itemId): int
    {
        return $this->rows->count($itemType, $itemId);
    }
}

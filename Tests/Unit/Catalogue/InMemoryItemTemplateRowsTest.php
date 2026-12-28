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

use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\ItemTemplateRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryItemTemplateRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class InMemoryItemTemplateRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use ItemTemplateRowsContract;

    private InMemoryItemTemplateRows $rows;

    protected function setUp(): void
    {
        $this->rows = new InMemoryItemTemplateRows();
    }

    protected function templateRows(): ItemTemplateRows
    {
        return $this->rows;
    }

    protected function storedLinkDates(string $itemType, int $itemId): ?array
    {
        return $this->rows->dates($itemType, $itemId);
    }
}

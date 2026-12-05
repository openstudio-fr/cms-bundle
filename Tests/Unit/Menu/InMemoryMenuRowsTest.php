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

namespace OpenStudio\CmsBundle\Tests\Unit\Menu;

use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Menu\MenuRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryMenuRows;

/**
 * The double the unit tests of the core read their menus from holds to the
 * contract of the storage, as the adapters do.
 */
final class InMemoryMenuRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use MenuRowsContract;

    private InMemoryMenuRows $rows;

    protected function setUp(): void
    {
        $this->rows = new InMemoryMenuRows();
    }

    protected function menuRows(): MenuRows
    {
        return $this->rows;
    }

    protected function storedMenuDates(int $menuId): array
    {
        return $this->rows->menuDates($menuId);
    }

    protected function storedEntryDates(int $entryId): array
    {
        return $this->rows->entryDates($entryId);
    }

    protected function storedTitleRows(int $menuId): int
    {
        return $this->rows->titleRows($menuId);
    }

    protected function storedLabelRows(int $entryId): int
    {
        return $this->rows->labelRows($entryId);
    }
}

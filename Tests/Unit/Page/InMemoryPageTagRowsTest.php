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

use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageTagRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageTagRows;

final class InMemoryPageTagRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use PageTagRowsContract;

    private InMemoryPageTagRows $rows;

    protected function setUp(): void
    {
        $this->rows = new InMemoryPageTagRows();
    }

    protected function pageTagRows(): PageTagRows
    {
        return $this->rows;
    }

    protected function storedTagDates(int $id): array
    {
        return $this->rows->dates($id);
    }
}

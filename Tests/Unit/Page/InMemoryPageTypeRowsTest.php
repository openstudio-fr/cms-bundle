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

use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageTypeRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageTypeRows;

final class InMemoryPageTypeRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use PageTypeRowsContract;

    private InMemoryPageTypeRows $rows;

    protected function setUp(): void
    {
        $this->rows = new InMemoryPageTypeRows();
    }

    protected function pageTypeRows(): PageTypeRows
    {
        return $this->rows;
    }

    protected function storedTypeDates(int $id): array
    {
        return $this->rows->dates($id);
    }

    protected function storedTypeTextRows(int $id): int
    {
        return $this->rows->textRows($id);
    }
}

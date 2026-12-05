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

namespace OpenStudio\CmsBundle\Tests\Unit\Content;

use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\Storage\ContentStepRows;
use OpenStudio\CmsBundle\Tests\Contract\Content\ContentStepRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryContentStepRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class InMemoryContentStepRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use ContentStepRowsContract;

    private InMemoryContentStepRows $rows;

    protected function setUp(): void
    {
        $this->rows = new InMemoryContentStepRows();
    }

    protected function stepRows(): ContentStepRows
    {
        return $this->rows;
    }

    protected function storedStepDates(int $id): array
    {
        return $this->rows->dates($id);
    }

    protected function storedStepCount(ContentKey $key): int
    {
        return $this->rows->count($key);
    }
}

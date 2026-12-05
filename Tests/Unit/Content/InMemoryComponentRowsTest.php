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

use OpenStudio\CmsBundle\Content\Site\Storage\ComponentRows;
use OpenStudio\CmsBundle\Tests\Contract\Content\ComponentRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryComponentRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The double the unit tests of the core read their components from holds to
 * the contract of the storage, as the adapters do.
 */
final class InMemoryComponentRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use ComponentRowsContract;

    private InMemoryComponentRows $rows;

    protected function setUp(): void
    {
        $this->rows = new InMemoryComponentRows();
    }

    protected function componentRows(): ComponentRows
    {
        return $this->rows;
    }

    protected function aGeneration(): int
    {
        return $this->rows->aGeneration();
    }

    protected function dropGeneration(int $id): void
    {
        $this->rows->dropGeneration($id);
    }

    protected function storedComponentDates(int $id): array
    {
        return $this->rows->dates($id);
    }
}

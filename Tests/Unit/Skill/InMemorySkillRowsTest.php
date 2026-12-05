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

namespace OpenStudio\CmsBundle\Tests\Unit\Skill;

use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Tests\Contract\Skill\SkillRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemorySkillRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The double the unit tests of the core read their skills from holds to the
 * contract of the storage, as the adapters do.
 */
final class InMemorySkillRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use SkillRowsContract;

    private InMemorySkillRows $rows;

    protected function setUp(): void
    {
        $this->rows = new InMemorySkillRows();
    }

    protected function skillRows(): SkillRows
    {
        return $this->rows;
    }

    protected function storedSkillDates(string $code): array
    {
        return $this->rows->dates($code);
    }
}

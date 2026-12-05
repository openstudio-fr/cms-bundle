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

namespace App\Tests\Skill;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Symfony\Skill\DbalSkillRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Skill\SkillRowsContract;

/**
 * The skills on a Symfony application: rows of `cms_skill` through DBAL.
 */
final class DbalSkillRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use SkillRowsContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalSkillRows::TABLE);
    }

    protected function skillRows(): SkillRows
    {
        $rows = self::getContainer()->get('test.'.SkillRows::class);
        self::assertInstanceOf(DbalSkillRows::class, $rows);

        return $rows;
    }

    protected function storedSkillDates(string $code): array
    {
        $row = $this->connection()->fetchNumeric('SELECT created_at, updated_at FROM '.DbalSkillRows::TABLE.' WHERE code = ?', [$code]);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

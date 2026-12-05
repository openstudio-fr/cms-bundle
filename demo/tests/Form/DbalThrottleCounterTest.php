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

namespace App\Tests\Form;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Form\Storage\ThrottleCounter;
use OpenStudio\CmsBundle\Form\ThrottleScope;
use OpenStudio\CmsBundle\Symfony\Form\DbalThrottleCounter;
use OpenStudio\CmsBundle\Tests\Contract\Form\ThrottleCounterContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalThrottleCounterTest extends KernelTestCase
{
    use ThrottleCounterContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalThrottleCounter::TABLE);
    }

    protected function counter(): ThrottleCounter
    {
        $counter = self::getContainer()->get('test.'.ThrottleCounter::class);
        self::assertInstanceOf(DbalThrottleCounter::class, $counter);

        return $counter;
    }

    protected function storedCounter(ThrottleScope $scope, string $subject): ?array
    {
        $row = $this->connection()->fetchNumeric('SELECT hits, expires_at FROM '.DbalThrottleCounter::TABLE.' WHERE scope = ? AND subject = ?', [$scope->value, $subject]);

        return \is_array($row) ? [(int) $row[0], (string) $row[1]] : null;
    }

    protected function storedCounters(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalThrottleCounter::TABLE);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

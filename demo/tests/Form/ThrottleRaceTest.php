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
use Doctrine\DBAL\DriverManager;
use OpenStudio\CmsBundle\Form\ThrottleScope;
use OpenStudio\CmsBundle\Symfony\Form\DbalThrottleCounter;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Twenty hits on one fresh counter at the same instant, from twenty processes each on its own connection:
 * the count every one of them gets back is its own, so no two pass the limit on the same count. A read
 * followed by a write gives most of them the same count; only real processes show it, one process runs one
 * query at a time. The Thelia side has the same proof (`SenderBurstTest`).
 */
final class ThrottleRaceTest extends KernelTestCase
{
    private const int PROCESSES = 20;

    private const string SUBJECT = 'race-subject';

    private string $results = '';

    protected function setUp(): void
    {
        if (!\function_exists('pcntl_fork') || !\function_exists('posix_kill')) {
            self::markTestSkipped('Needs pcntl and posix to hit from several processes at once.');
        }

        $this->connection()->executeStatement('DELETE FROM '.DbalThrottleCounter::TABLE);
        $this->results = sys_get_temp_dir().'/cms-throttle-race-'.bin2hex(random_bytes(6));
        mkdir($this->results);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->results.'/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->results)) {
            rmdir($this->results);
        }

        if (isset($this->results) && \function_exists('pcntl_fork')) {
            $this->connection()->executeStatement('DELETE FROM '.DbalThrottleCounter::TABLE);
        }

        parent::tearDown();
    }

    public function testTwentyConcurrentHitsEachGetTheirOwnCount(): void
    {
        $params = $this->connection()->getParams();
        $inherited = $this->connection();
        // Every process waits for the same instant, so the hits reach the database together.
        $start = microtime(true) + 1.0;
        $children = [];

        for ($process = 0; $process < self::PROCESSES; ++$process) {
            $pid = pcntl_fork();
            self::assertNotSame(-1, $pid, 'Could not fork.');

            if (0 === $pid) {
                $this->hitFromAChild($params, $start, $process, $inherited);
            }

            $children[] = $pid;
        }

        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $answers = array_map(static fn (string $file): string => (string) file_get_contents($file), glob($this->results.'/*') ?: []);

        self::assertCount(self::PROCESSES, $answers, 'A process died before answering: '.implode(', ', $answers));
        $counts = array_map(intval(...), $answers);
        sort($counts);
        self::assertSame(range(1, self::PROCESSES), $counts, 'Two hits read the same count: '.implode(',', $answers));
        self::assertSame(self::PROCESSES, (int) $this->connection()->fetchOne('SELECT hits FROM '.DbalThrottleCounter::TABLE.' WHERE scope = ? AND subject = ?', [ThrottleScope::Sender->value, self::SUBJECT]));
    }

    /**
     * Runs in the forked process and never returns: it opens its own connection, keeps the inherited one
     * referenced (dropped, its destructor would close the socket the parent uses) and ends with SIGKILL.
     *
     * @param array<string, mixed> $params
     */
    private function hitFromAChild(array $params, float $start, int $process, Connection $inherited): never
    {
        try {
            $own = DriverManager::getConnection($params);
            $counter = new DbalThrottleCounter($own);
            time_nanosleep(0, max(0, (int) (($start - microtime(true)) * 1e9)));
            $answer = (string) $counter->hit(ThrottleScope::Sender, self::SUBJECT, new \DateTimeImmutable('2026-06-01 10:00:00'), 3600);
        } catch (\Throwable $throwable) {
            $answer = $throwable::class.': '.$throwable->getMessage();
        }

        file_put_contents($this->results.'/'.$process, $answer);

        posix_kill(getmypid(), \SIGKILL);

        exit(1);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

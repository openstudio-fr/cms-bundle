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

namespace App\Tests\Generation;

use App\Kernel;
use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\KeptPrompts;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Maintenance\MaintenancePurges;
use OpenStudio\CmsBundle\Symfony\Generation\AiUsageEntry;
use OpenStudio\CmsBundle\Symfony\Generation\DbalAiUsageLog;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * `prompt_retention_days` of `openstudio_cms.ai`, end to end: an application that gives 7 days has the prompts of its usage
 * log and of the ledger of the generator emptied after 7 days, not after the 30 of the default. The demonstration gives the
 * value through `DEMO_PROMPT_RETENTION_DAYS` (a container of its own, `Kernel::getCacheDir()`).
 */
final class PromptRetentionDaysTest extends KernelTestCase
{
    private const int DAYS = 7;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->variable('DEMO_AI', 'mock');
        $this->variable('DEMO_PROMPT_RETENTION_DAYS', (string) self::DAYS);
        self::bootKernel();
        $this->connection()->executeStatement('DELETE FROM `cms_page_generation`');
        $this->connection()->executeStatement('DELETE FROM `cms_ai_usage_log`');
    }

    protected function tearDown(): void
    {
        $this->connection()->executeStatement('DELETE FROM `cms_page_generation`');
        $this->connection()->executeStatement('DELETE FROM `cms_ai_usage_log`');
        self::ensureKernelShutdown();
        $this->variable('DEMO_AI', null);
        $this->variable('DEMO_PROMPT_RETENTION_DAYS', null);
        parent::tearDown();
    }

    public function testTheApplicationGivesItsDaysToBothPurges(): void
    {
        $prompts = self::getContainer()->get('test.'.KeptPrompts::class);
        self::assertInstanceOf(KeptPrompts::class, $prompts);

        self::assertSame(self::DAYS, $prompts->retentionDays());
    }

    public function testEachNumberOfDaysIsAContainerOfItsOwn(): void
    {
        $directories = [];

        foreach (['', '1', '11', '7'] as $days) {
            $this->variable('DEMO_PROMPT_RETENTION_DAYS', '' === $days ? null : $days);
            $directories[$days] = (new Kernel('test', true))->getCacheDir();
        }

        self::assertCount(4, array_unique($directories), json_encode($directories) ?: '');
    }

    public function testAPromptOlderThanTheDaysOfTheApplicationGoesAndAYoungerOneStays(): void
    {
        $oldLine = $this->line('Ten days old.', 10);
        $youngLine = $this->line('Three days old.', 3);
        $oldRow = $this->row($oldLine, 'The ledger row of the old line.', 10);
        $youngRow = $this->row($youngLine, 'The ledger row of the young line.', 3);
        $refusedOld = $this->row(null, 'A call refused before it reached the log, ten days old.', 10);
        $refusedYoung = $this->row(null, 'A call refused before it reached the log, three days old.', 3);
        $purges = self::getContainer()->get('test.'.MaintenancePurges::class);
        self::assertInstanceOf(MaintenancePurges::class, $purges);

        // Twice: the ledger follows the line of the log, emptied by the same run or at the latest by the next one.
        $purges->run(false);
        $purges->run(false);

        self::assertNull($this->logPrompt($oldLine), 'Ten days is past the 7 of the application (and short of the 30 of the default).');
        self::assertSame('Three days old.', $this->logPrompt($youngLine));
        self::assertNull($this->ledgerPrompt($oldRow), 'The ledger follows the line of the log.');
        self::assertSame('The ledger row of the young line.', $this->ledgerPrompt($youngRow));
        self::assertNull($this->ledgerPrompt($refusedOld), 'A row with no line goes after the days of the application.');
        self::assertSame('A call refused before it reached the log, three days old.', $this->ledgerPrompt($refusedYoung));
    }

    private function variable(string $name, ?string $value): void
    {
        if (null === $value) {
            unset($_SERVER[$name], $_ENV[$name]);
            putenv($name);

            return;
        }

        $_SERVER[$name] = $_ENV[$name] = $value;
        putenv($name.'='.$value);
    }

    private function line(string $prompt, int $daysOld): int
    {
        $log = self::getContainer()->get('test.'.DbalAiUsageLog::class);
        self::assertInstanceOf(DbalAiUsageLog::class, $log);
        $id = $log->record(new AiUsageEntry('theliacms.text', 'mock-fast', null, 1, 1, 0, 0, 'stop', 'done', $prompt));
        $this->connection()->executeStatement('UPDATE `cms_ai_usage_log` SET `created_at` = ? WHERE `id` = ?', [$this->ago($daysOld), $id]);

        return $id;
    }

    private function row(?int $logId, string $prompt, int $daysOld): int
    {
        $ledger = self::getContainer()->get('test.'.GenerationLedger::class);
        self::assertInstanceOf(GenerationLedger::class, $ledger);
        $id = $ledger->add(new LedgerValues('page', random_int(1000, 1000000), 'fr_FR', 'brief', 'done', prompt: $prompt, logId: $logId, costUsd: '0.000000'));
        $this->connection()->executeStatement('UPDATE `cms_page_generation` SET `created_at` = ? WHERE `id` = ?', [$this->ago($daysOld), $id]);

        return $id;
    }

    private function ago(int $days): string
    {
        return date('Y-m-d H:i:s', strtotime(\sprintf('-%d days', $days)));
    }

    private function logPrompt(int $id): ?string
    {
        $prompt = $this->connection()->fetchOne('SELECT `prompt` FROM `cms_ai_usage_log` WHERE `id` = ?', [$id]);

        return false === $prompt ? null : $prompt;
    }

    private function ledgerPrompt(int $id): ?string
    {
        $ledger = self::getContainer()->get('test.'.GenerationLedger::class);
        self::assertInstanceOf(GenerationLedger::class, $ledger);

        return $ledger->find($id)?->values->prompt;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

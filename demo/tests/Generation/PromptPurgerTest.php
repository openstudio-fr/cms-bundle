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

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Maintenance\MaintenancePurges;
use OpenStudio\CmsBundle\Symfony\Generation\AiUsageEntry;
use OpenStudio\CmsBundle\Symfony\Generation\DbalAiUsageLog;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The prompts of the ledger of the generator on a Symfony application: emptied by the purge of the application once
 * the line of the usage log they name no longer keeps its own, with no duration of their own.
 */
final class PromptPurgerTest extends KernelTestCase
{
    private const string SUBJECT = 'CMS generator prompts (as the AI usage log of the bundle)';

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM `cms_page_generation`');
        $this->connection()->executeStatement('DELETE FROM `cms_ai_usage_log`');
    }

    public function testThePurgeOfTheApplicationEmptiesThePromptsTheUsageLogNoLongerKeeps(): void
    {
        $kept = $this->row($this->line('The prompt of the call.'), 'Its line keeps its prompt.');
        $emptied = $this->row($this->line(null), 'Its line was emptied.');
        $purges = self::getContainer()->get('test.'.MaintenancePurges::class);
        self::assertInstanceOf(MaintenancePurges::class, $purges);

        self::assertSame('1 to empty', $this->reportOf($purges->run(true)));
        self::assertSame('Its line was emptied.', $this->prompt($emptied), 'A dry run changes nothing.');

        self::assertSame('1 emptied', $this->reportOf($purges->run(false)));
        self::assertNull($this->prompt($emptied));
        self::assertSame('Its line keeps its prompt.', $this->prompt($kept));
        self::assertSame('0 emptied', $this->reportOf($purges->run(false)), 'Nothing is emptied twice.');
    }

    /**
     * @param list<\OpenStudio\CmsBundle\Maintenance\PurgeReport> $reports
     */
    private function reportOf(array $reports): string
    {
        foreach ($reports as $report) {
            if (self::SUBJECT === $report->subject) {
                return trim(substr(strip_tags($report->line()), \strlen(self::SUBJECT) + 1));
            }
        }

        self::fail('The purge of the prompts of the ledger is not registered.');
    }

    private function line(?string $prompt): int
    {
        $log = self::getContainer()->get('test.'.DbalAiUsageLog::class);
        self::assertInstanceOf(DbalAiUsageLog::class, $log);

        return $log->record(new AiUsageEntry('theliacms.text', 'mock-fast', null, 1, 1, 0, 0, 'stop', 'done', $prompt));
    }

    private function row(int $logId, string $prompt): int
    {
        $ledger = self::getContainer()->get('test.'.GenerationLedger::class);
        self::assertInstanceOf(GenerationLedger::class, $ledger);

        return $ledger->add(new LedgerValues('page', random_int(1000, 1000000), 'fr_FR', 'brief', 'done', prompt: $prompt, logId: $logId, costUsd: '0.000000'));
    }

    private function prompt(int $id): ?string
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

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
use OpenStudio\CmsBundle\Generation\Ai\Gateway\KeptPrompts;
use OpenStudio\CmsBundle\Symfony\Ai\AiConfiguration;
use OpenStudio\CmsBundle\Symfony\Generation\AiUsageEntry;
use OpenStudio\CmsBundle\Symfony\Generation\DbalAiUsageLog;
use OpenStudio\CmsBundle\Symfony\Generation\LoggedPrompts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Generation\KeptPromptsContract;

/**
 * The prompts the usage log of the bundle still keeps (`cms_ai_usage_log`, emptied by the purge of the AI after the days
 * the application keeps them): the ledger of the generator follows them, with no duration of its own.
 */
final class LoggedPromptsTest extends KernelTestCase
{
    use KeptPromptsContract;

    protected function keptPrompts(): KeptPrompts
    {
        $prompts = self::getContainer()->get('test.'.KeptPrompts::class);
        self::assertInstanceOf(LoggedPrompts::class, $prompts);

        return $prompts;
    }

    protected function hostLogged(?string $prompt): int
    {
        $log = self::getContainer()->get('test.'.DbalAiUsageLog::class);
        self::assertInstanceOf(DbalAiUsageLog::class, $log);

        return $log->record(new AiUsageEntry('theliacms.text', 'mock-fast', null, 1, 1, 0, 0, 'stop', 'done', $prompt));
    }

    protected function missingLogId(): int
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return (int) $connection->fetchOne('SELECT COALESCE(MAX(`id`), 0) FROM `cms_ai_usage_log`') + 1000000;
    }

    public function testTheDaysAreTheOnesTheApplicationGives(): void
    {
        $log = self::getContainer()->get('test.'.DbalAiUsageLog::class);
        self::assertInstanceOf(DbalAiUsageLog::class, $log);

        self::assertSame(7, (new LoggedPrompts($log, 7))->retentionDays(), 'The `prompt_retention_days` of `openstudio_cms.ai`, as SymfonyServices hands it over.');
    }

    protected function hostRetentionDays(): int
    {
        // The demonstration gives no `prompt_retention_days`: the default of the bundle.
        return AiConfiguration::DEFAULT_PROMPT_RETENTION_DAYS;
    }
}

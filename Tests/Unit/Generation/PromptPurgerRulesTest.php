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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation;

use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Generation\PromptPurger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Support\InMemoryGenerationLedger;
use OpenStudio\CmsBundle\Tests\Support\InMemoryKeptPrompts;

/**
 * The rule of the purge of the prompts of the ledger, on the ports alone: a prompt lives as long as the line of the
 * usage log it names keeps its own, and a row that names none lives the days of the host.
 */
final class PromptPurgerRulesTest extends TestCase
{
    use ClockSensitiveTrait;

    private InMemoryGenerationLedger $ledger;

    protected function setUp(): void
    {
        $this->ledger = new InMemoryGenerationLedger();
    }

    public function testAPromptGoesWhenTheLogNoLongerKeepsItsOwnOrAfterTheDaysOfTheHost(): void
    {
        $log = new InMemoryKeptPrompts(10);
        $ids = [
            'old' => $this->row('2030-01-01 10:00:00', null, 'Named no line, 12 days ago.'),
            'kept' => $this->row('2030-01-01 10:00:00', $log->log('kept'), 'Its line keeps its prompt.'),
            'emptied' => $this->row('2030-01-12 10:00:00', $log->log(null), 'Its line was emptied.'),
            'gone' => $this->row('2030-01-12 10:00:00', 987654, 'Its line is gone.'),
            'recent' => $this->row('2030-01-12 10:00:00', null, 'Named no line, 1 day ago.'),
        ];
        $now = new \DateTimeImmutable('2030-01-13 10:00:00');
        $purger = new PromptPurger($this->ledger, $log);

        self::assertSame(3, $purger->purge(dryRun: true, now: $now), 'Counted, nothing changed.');
        self::assertSame('Its line was emptied.', $this->prompt($ids['emptied']));

        self::assertSame(3, $purger->purge(dryRun: false, now: $now));

        self::assertNull($this->prompt($ids['old']), 'The days are the ones the host keeps a prompt (10 here).');
        self::assertSame('Its line keeps its prompt.', $this->prompt($ids['kept']), 'A row that names a line follows the line, whatever its age.');
        self::assertNull($this->prompt($ids['emptied']));
        self::assertNull($this->prompt($ids['gone']));
        self::assertSame('Named no line, 1 day ago.', $this->prompt($ids['recent']));
        self::assertSame(0, $purger->purge(dryRun: false, now: $now), 'A second run finds nothing.');
    }

    public function testTheDaysOfTheHostAreCountedFromNow(): void
    {
        $id = $this->row('2030-01-01 10:00:00', null, 'Named no line.');
        $purger = new PromptPurger($this->ledger, new InMemoryKeptPrompts(30));

        self::assertSame(0, $purger->purge(dryRun: false, now: new \DateTimeImmutable('2030-01-31 09:00:00')), 'Not yet 30 days.');
        self::assertSame(1, $purger->purge(dryRun: false, now: new \DateTimeImmutable('2030-01-31 11:00:00')));
        self::assertNull($this->prompt($id));
    }

    public function testTheMaintenanceLineCountsWhatGoesAndHonoursTheDryRun(): void
    {
        $log = new InMemoryKeptPrompts();
        $id = $this->row('2030-01-01 10:00:00', $log->log(null), 'Its line was emptied.');
        $purger = new PromptPurger($this->ledger, $log);

        $dry = $purger->purgeDue(true);
        self::assertSame('CMS generator prompts (as the AI log of the core)', $dry->subject);
        self::assertStringContainsString('1 to empty', strip_tags($dry->line()));
        self::assertSame('Its line was emptied.', $this->prompt($id), 'A dry run changes nothing.');

        self::assertStringContainsString('1 emptied', strip_tags($purger->purgeDue(false)->line()));
        self::assertNull($this->prompt($id));
    }

    private function row(string $at, ?int $logId, string $prompt): int
    {
        self::mockTime($at);

        return $this->ledger->add(new LedgerValues('page', 1, 'fr_FR', 'brief', 'done', prompt: $prompt, brief: '{"text":"brief"}', logId: $logId, costUsd: '0.000000'));
    }

    private function prompt(int $id): ?string
    {
        return $this->ledger->find($id)?->values->prompt;
    }
}

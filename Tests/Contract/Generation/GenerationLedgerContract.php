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

namespace TheliaCMS\Tests\Contract\Generation;

use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerProgress;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;

/**
 * The contract of the storage of the ledger of the calls to the model, written
 * once and run with each adapter: every value of a row read back as written,
 * the newest first by creation date then by id, dates from the clock of the
 * core, and the interruption of a silent call that keeps them.
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait GenerationLedgerContract
{
    abstract protected function ledger(): GenerationLedger;

    /** The last target id aTarget() gave. */
    private int $lastTarget = 0;

    public function testARowReadsBackWithEveryValueItWasGiven(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $values = new LedgerValues(
            targetType: 'product',
            targetId: $this->aTarget(),
            locale: 'fr_FR',
            kind: 'translation',
            status: 'failed',
            prompt: 'Le prompt',
            brief: '{"text":"Le brief"}',
            model: 'claude-x',
            requestId: 'req_01',
            logId: 77,
            stopReason: 'max_tokens',
            stopCategory: 'length',
            inputTokens: 1200,
            outputTokens: 340,
            cacheReadTokens: 56,
            cacheWriteTokens: 78,
            turns: 3,
            costUsd: '12.345678',
            durationMs: 4567,
            error: 'Something broke',
            document: '{"sections":[]}',
            provenance: '{"model":"claude-x"}',
            webPages: '[{"url":"https://example.com"}]',
            leftOut: '["a photo"]',
            effort: 'high',
            corrections: 2,
            retries: 1,
            tools: '{"search_pages":2}',
            createdBy: 5,
        );
        $id = $this->ledger()->add($values);
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertEquals(new LedgerEntry($id, $values, $now, $now), $this->ledger()->find($id));
    }

    public function testAnUnknownRowIsNotFound(): void
    {
        $id = $this->ledger()->add($this->values($this->aTarget()));

        self::assertNull($this->ledger()->find($id + 1000));
    }

    public function testOverwritingWritesEveryValueAgainAndKeepsTheCreationDate(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $target = $this->aTarget();
        $id = $this->ledger()->add(new LedgerValues('page', $target, 'fr_FR', 'brief', 'running', prompt: 'prompt', model: 'm1', costUsd: '0.000000', effort: 'low', createdBy: 3));

        self::mockTime('2026-06-01 10:05:00');
        $values = new LedgerValues('page', $target, 'fr_FR', 'brief', 'done', prompt: 'prompt', model: 'm2', inputTokens: 10, turns: 2, costUsd: '0.120000', document: '{}');
        $this->ledger()->overwrite($id, $values);
        $this->ledger()->overwrite($id + 1000, $values);

        self::assertEquals(new LedgerEntry($id, $values, new \DateTimeImmutable('2026-06-01 10:00:00'), new \DateTimeImmutable('2026-06-01 10:05:00')), $this->ledger()->find($id));
        self::assertNull($this->ledger()->find($id + 1000), 'An unknown row is not added.');
    }

    public function testTouchingWritesTheProgressOfARunningRowOnly(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $target = $this->aTarget();
        $running = $this->ledger()->add($this->values($target, status: 'running'));
        $done = $this->ledger()->add($this->values($target, status: 'done'));

        self::mockTime('2026-06-01 10:01:30');
        $progress = new LedgerProgress('claude-x', 100, 20, 5, 6, 2, 900, '0.010000', 41);
        $this->ledger()->touch($running, $progress);
        $this->ledger()->touch($done, $progress);

        $touched = $this->ledger()->find($running);
        self::assertNotNull($touched);
        self::assertSame(
            ['claude-x', 100, 20, 5, 6, 2, 900, '0.010000', 41, 'running'],
            [$touched->values->model, $touched->values->inputTokens, $touched->values->outputTokens, $touched->values->cacheReadTokens, $touched->values->cacheWriteTokens, $touched->values->turns, $touched->values->durationMs, $touched->values->costUsd, $touched->values->logId, $touched->values->status],
        );
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:01:30'), $touched->updatedAt);
        self::assertEquals(new LedgerEntry($done, $this->values($target, status: 'done'), new \DateTimeImmutable('2026-06-01 10:00:00'), new \DateTimeImmutable('2026-06-01 10:00:00')), $this->ledger()->find($done));
    }

    public function testTheLatestRunningRowIsTheNewestOfTheTargetInTheLanguage(): void
    {
        $target = $this->aTarget();
        $older = $this->ledger()->add($this->values($target, status: 'running'));
        $newer = $this->ledger()->add($this->values($target, status: 'running'));
        $this->ledger()->add($this->values($target, status: 'done'));
        $this->ledger()->add($this->values($target, locale: 'en_US', status: 'running'));
        $this->ledger()->add($this->values($this->aTarget(), status: 'running'));
        $this->ledger()->add($this->values($target, type: 'product', status: 'running'));

        self::assertSame($newer, $this->ledger()->latestRunning('page', $target, 'fr_FR')?->id);
        self::assertNotSame($older, $newer);
        self::assertNull($this->ledger()->latestRunning('page', $target, 'de_DE'));
    }

    public function testASilentRunningRowIsInterruptedAndKeepsItsDates(): void
    {
        $target = $this->aTarget();
        self::mockTime('2026-06-01 10:00:00');
        $silent = $this->ledger()->add($this->values($target, status: 'running'));
        $silentDone = $this->ledger()->add($this->values($target, status: 'done'));
        $silentElsewhere = $this->ledger()->add($this->values($target, locale: 'en_US', status: 'running'));
        $silentOtherTarget = $this->ledger()->add($this->values($this->aTarget(), status: 'running'));
        $silentOtherType = $this->ledger()->add($this->values($target, type: 'product', status: 'running'));
        self::mockTime('2026-06-01 10:30:00');
        $alive = $this->ledger()->add($this->values($target, status: 'running'));

        self::mockTime('2026-06-01 10:45:00');
        $this->ledger()->interruptSilentSince(new \DateTimeImmutable('2026-06-01 10:30:00'), 'page', $target, 'fr_FR');

        self::assertSame(
            ['interrupted', 'done', 'running', 'running', 'running', 'running'],
            array_map(fn (int $id): ?string => $this->ledger()->find($id)?->values->status, [$silent, $silentDone, $silentElsewhere, $silentOtherTarget, $silentOtherType, $alive]),
        );
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:00:00'), $this->ledger()->find($silent)?->updatedAt, 'The interruption keeps the dates.');

        $this->ledger()->interruptSilentSince(new \DateTimeImmutable('2026-06-01 10:30:00'), 'page');

        self::assertSame(
            ['interrupted', 'interrupted', 'running', 'running'],
            array_map(fn (int $id): ?string => $this->ledger()->find($id)?->values->status, [$silentElsewhere, $silentOtherTarget, $silentOtherType, $alive]),
            'Without a target nor a language, every silent row of the type.',
        );
    }

    public function testTheLatestOfAKindIsTheNewestByCreationThenById(): void
    {
        $target = $this->aTarget();
        self::mockTime('2026-06-01 10:00:00');
        $this->ledger()->add($this->values($target, kind: 'brief', prompt: 'first'));
        $sameSecond = $this->ledger()->add($this->values($target, kind: 'brief', prompt: 'second'));
        $this->ledger()->add($this->values($target, kind: 'translation'));
        $this->ledger()->add($this->values($target, locale: 'en_US', kind: 'brief'));

        self::assertSame($sameSecond, $this->ledger()->latestOfKind('page', $target, 'fr_FR', 'brief')?->id, 'Created in the same second: the higher id.');

        self::mockTime('2026-06-01 11:00:00');
        $later = $this->ledger()->add($this->values($target, kind: 'brief'));
        $this->ledger()->overwrite($later, $this->values($target, kind: 'brief'));
        self::mockTime('2026-06-01 10:30:00');
        $higherIdCreatedBefore = $this->ledger()->add($this->values($target, kind: 'brief'));

        self::assertGreaterThan($later, $higherIdCreatedBefore);
        self::assertSame($later, $this->ledger()->latestOfKind('page', $target, 'fr_FR', 'brief')?->id, 'The creation date first, the id after.');
        self::assertNull($this->ledger()->latestOfKind('page', $target, 'fr_FR', 'manual'));
    }

    public function testTheHistoryIsNewestFirstInOneLanguageOrInAllAndLimited(): void
    {
        $target = $this->aTarget();
        self::mockTime('2026-06-01 09:00:00');
        $oldest = $this->ledger()->add($this->values($target));
        self::mockTime('2026-06-01 10:00:00');
        $english = $this->ledger()->add($this->values($target, locale: 'en_US'));
        $middle = $this->ledger()->add($this->values($target));
        self::mockTime('2026-06-01 11:00:00');
        $newest = $this->ledger()->add($this->values($target));
        $this->ledger()->add($this->values($this->aTarget()));
        $this->ledger()->add($this->values($target, type: 'product'));

        $ids = static fn (array $entries): array => array_map(static fn (LedgerEntry $entry): int => $entry->id, $entries);

        self::assertSame([$newest, $middle, $oldest], $ids($this->ledger()->history('page', $target, 'fr_FR', 10)));
        self::assertSame([$newest, $middle], $ids($this->ledger()->history('page', $target, 'fr_FR', 2)));
        self::assertSame([$newest, $middle, $english, $oldest], $ids($this->ledger()->history('page', $target, null, 10)));
    }

    public function testRowsOfKindsAndAStatusComeOldestFirst(): void
    {
        $target = $this->aTarget();
        $brief = $this->ledger()->add($this->values($target, kind: 'brief'));
        $failed = $this->ledger()->add($this->values($target, kind: 'brief', status: 'failed'));
        $translation = $this->ledger()->add($this->values($this->aTarget(), kind: 'translation'));
        $manual = $this->ledger()->add($this->values($target, kind: 'manual'));

        $ids = array_map(static fn (LedgerEntry $entry): int => $entry->id, $this->ledger()->withKindsAndStatus(['brief', 'translation'], 'done'));

        self::assertSame([$brief, $translation], array_values(array_intersect($ids, [$brief, $failed, $translation, $manual])));
        self::assertSame([], $this->ledger()->withKindsAndStatus([], 'done'));
    }

    public function testRetargetingMovesTheRowsOfTheTypeAndOfTheTargetOnly(): void
    {
        $component = $this->aTarget();
        $unsaved = $this->ledger()->add($this->values(0, type: 'component'));
        $otherUnsaved = $this->ledger()->add($this->values(0, type: 'component'));
        $ofAPage = $this->ledger()->add($this->values(0, type: 'page'));
        $ofAnother = $this->ledger()->add($this->values($this->aTarget(), type: 'component'));

        $this->ledger()->retarget([$unsaved, $ofAPage, $ofAnother], 'component', 0, $component);
        $this->ledger()->retarget([], 'component', 0, $component);

        self::assertSame(
            [$component, 0, 0],
            array_map(fn (int $id): ?int => $this->ledger()->find($id)?->values->targetId, [$unsaved, $otherUnsaved, $ofAPage]),
        );
        self::assertNotSame($component, $this->ledger()->find($ofAnother)?->values->targetId);
    }

    public function testTheSpendSinceAMomentSumsTheRowsCreatedSince(): void
    {
        self::mockTime('2030-01-01 08:00:00');
        $this->ledger()->add($this->values($this->aTarget(), costUsd: '1.500000'));
        self::mockTime('2030-01-01 09:00:00');
        $this->ledger()->add($this->values($this->aTarget(), costUsd: '2.250000'));
        $this->ledger()->add($this->values($this->aTarget(), costUsd: null));

        self::assertEqualsWithDelta(2.25, $this->ledger()->spentSince(new \DateTimeImmutable('2030-01-01 09:00:00')), 0.000001);
        self::assertEqualsWithDelta(3.75, $this->ledger()->spentSince(new \DateTimeImmutable('2030-01-01 08:00:00')), 0.000001);
        self::assertSame(0.0, $this->ledger()->spentSince(new \DateTimeImmutable('2030-01-02 00:00:00')));
    }

    private function values(int $targetId, string $type = 'page', string $locale = 'fr_FR', string $kind = 'brief', string $status = 'done', ?string $prompt = null, ?string $costUsd = '0.000000'): LedgerValues
    {
        return new LedgerValues($type, $targetId, $locale, $kind, $status, prompt: $prompt, costUsd: $costUsd);
    }

    private function aTarget(): int
    {
        if (0 === $this->lastTarget) {
            $this->lastTarget = random_int(1000000, 1900000000);
        }

        return ++$this->lastTarget;
    }
}

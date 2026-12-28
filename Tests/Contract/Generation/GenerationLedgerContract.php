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

namespace OpenStudio\CmsBundle\Tests\Contract\Generation;

use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerProgress;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;

/**
 * The contract of the storage of the ledger of the calls to the model, written
 * once and run with each adapter: every value of a row read back as written,
 * the newest first by creation date then by id, dates from the clock of the
 * core, the interruption of a silent call that keeps them, and the hold of a
 * target in a language (claim()), refused to a second row.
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
            reply: 'J’ai raccourci l’introduction.',
            changedSections: '["intro","faq"]',
        );
        $id = $this->ledger()->add($values);
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertEquals(new LedgerEntry($id, $values, $now, $now), $this->ledger()->find($id));
    }

    public function testAClaimedRowReadsBackWithEveryValueItWasGivenAndTheDatesOfTheClock(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $values = new LedgerValues('page', $this->aTarget(), 'fr_FR', 'brief', 'running', prompt: 'Le prompt', brief: '{"text":"Le brief"}', costUsd: '0.000000', createdBy: 5);

        $id = $this->ledger()->claim($values);

        self::assertNotNull($id);
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');
        self::assertEquals(new LedgerEntry($id, $values, $now, $now), $this->ledger()->find($id));
    }

    public function testASecondClaimOfTheSameTargetAndLanguageIsRefusedAndWritesNoRow(): void
    {
        $target = $this->aTarget();
        $other = $this->aTarget();
        $first = $this->ledger()->claim($this->values($target, status: 'running'));
        $otherFirst = $this->ledger()->claim($this->values($other, status: 'running'));

        self::assertNotNull($first);
        self::assertNotNull($otherFirst);
        self::assertNull($this->ledger()->claim($this->values($target, status: 'running', prompt: 'second')));
        self::assertNull($this->ledger()->claim($this->values($other, status: 'running', prompt: 'second')));
        self::assertCount(1, $this->ledger()->history('page', $target, null, 10), 'A refused claim writes no row.');
        self::assertCount(1, $this->ledger()->history('page', $other, null, 10));
        self::assertSame($first, $this->ledger()->latestRunning('page', $target, 'fr_FR')?->id, 'The refused claim leaves the first call as the latest running.');
        self::assertSame($otherFirst, $this->ledger()->latestRunning('page', $other, 'fr_FR')?->id);
        self::assertNull($this->ledger()->claim($this->values($target, status: 'running')), 'Refused again: a refusal holds nothing, gives nothing back.');
    }

    public function testAnotherLanguageAnotherTargetAndAnotherTypeAreNotHeldUp(): void
    {
        $target = $this->aTarget();

        self::assertNotNull($this->ledger()->claim($this->values($target, status: 'running')));
        self::assertNotNull($this->ledger()->claim($this->values($target, locale: 'en_US', status: 'running')), 'Another language.');
        self::assertNotNull($this->ledger()->claim($this->values($target, locale: 'de_DE', status: 'running')), 'A third language.');
        self::assertNotNull($this->ledger()->claim($this->values($this->aTarget(), status: 'running')), 'Another target.');
        self::assertNotNull($this->ledger()->claim($this->values($this->aTarget(), status: 'running')), 'A third target.');
        self::assertNotNull($this->ledger()->claim($this->values($target, type: 'product', status: 'running')), 'Another type.');
        self::assertNotNull($this->ledger()->claim($this->values($target, type: 'component', status: 'running')), 'A third type.');
        self::assertNull($this->ledger()->claim($this->values($target, locale: 'en_US', status: 'running')), 'Each language holds its own.');
        self::assertNull($this->ledger()->claim($this->values($target, type: 'product', status: 'running')), 'Each type holds its own.');
    }

    public function testTheHoldIsGivenBackWhenTheRowIsWrittenAgain(): void
    {
        $target = $this->aTarget();
        $other = $this->aTarget();
        $held = $this->ledger()->claim($this->values($target, status: 'running'));
        $otherHeld = $this->ledger()->claim($this->values($other, status: 'running'));
        self::assertNotNull($held);

        $this->ledger()->overwrite($held, $this->values($target, status: 'done'));

        self::assertNotNull($this->ledger()->claim($this->values($target, status: 'running')), 'The page is free again.');
        self::assertNull($this->ledger()->claim($this->values($other, status: 'running')), 'The hold of another row stays.');
        self::assertNotNull($otherHeld);
        $this->ledger()->overwrite($otherHeld + 1000, $this->values($other, status: 'done'));
        self::assertNull($this->ledger()->claim($this->values($other, status: 'running')), 'An unknown row gives nothing back.');
    }

    public function testTheHoldStaysWhileTheRowIsTouched(): void
    {
        $target = $this->aTarget();
        $held = $this->ledger()->claim($this->values($target, status: 'running'));
        self::assertNotNull($held);

        $this->ledger()->touch($held, new LedgerProgress('claude-x', 1, 2, 3, 4, 1, 100, '0.010000', null));

        self::assertNull($this->ledger()->claim($this->values($target, status: 'running')));
    }

    public function testTheHoldOfASilentRowIsGivenBackWhenItIsInterrupted(): void
    {
        $target = $this->aTarget();
        $english = $this->aTarget();
        $another = $this->aTarget();
        self::mockTime('2026-06-01 10:00:00');
        $this->ledger()->claim($this->values($target, status: 'running'));
        $this->ledger()->claim($this->values($target, locale: 'en_US', status: 'running'));
        $this->ledger()->claim($this->values($another, status: 'running'));
        $this->ledger()->claim($this->values($english, type: 'product', status: 'running'));
        self::mockTime('2026-06-01 10:30:00');
        $alive = $this->aTarget();
        $this->ledger()->claim($this->values($alive, status: 'running'));

        self::mockTime('2026-06-01 10:45:00');
        $this->ledger()->interruptSilentSince(new \DateTimeImmutable('2026-06-01 10:30:00'), 'page', $target, 'fr_FR');

        self::assertNotNull($this->ledger()->claim($this->values($target, status: 'running')), 'The silent row of the target and language gave its hold back.');
        self::assertNull($this->ledger()->claim($this->values($target, locale: 'en_US', status: 'running')), 'Another language keeps its hold.');
        self::assertNull($this->ledger()->claim($this->values($another, status: 'running')), 'Another target keeps its hold.');

        $this->ledger()->interruptSilentSince(new \DateTimeImmutable('2026-06-01 10:30:00'), 'page');

        self::assertNotNull($this->ledger()->claim($this->values($target, locale: 'en_US', status: 'running')));
        self::assertNotNull($this->ledger()->claim($this->values($another, status: 'running')));
        self::assertNull($this->ledger()->claim($this->values($alive, status: 'running')), 'A row touched since keeps its hold.');
        self::assertNull($this->ledger()->claim($this->values($english, type: 'product', status: 'running')), 'Another type keeps its hold.');
    }

    public function testARunningRowWrittenByAddHoldsNothing(): void
    {
        $target = $this->aTarget();
        $other = $this->aTarget();
        $text = $this->ledger()->add($this->values($target, kind: 'text', status: 'running'));
        $otherText = $this->ledger()->add($this->values($other, kind: 'text', status: 'running'));
        $this->ledger()->add($this->values($target, kind: 'text', status: 'running'));

        $claimed = $this->ledger()->claim($this->values($target, status: 'running'));
        $otherClaimed = $this->ledger()->claim($this->values($other, status: 'running'));

        self::assertNotNull($claimed);
        self::assertNotNull($otherClaimed);
        self::assertGreaterThan($text, $claimed);
        self::assertGreaterThan($otherText, $otherClaimed);
        self::assertSame($claimed, $this->ledger()->latestRunning('page', $target, 'fr_FR')?->id);
        $this->ledger()->add($this->values($target, status: 'running'));
        self::assertCount(4, $this->ledger()->history('page', $target, null, 10), 'A row added after the claim is written all the same.');
        self::assertNull($this->ledger()->claim($this->values($target, status: 'running')));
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

    public function testAReplyOfSixHundredCharactersReadsBackToTheByteAndNoReplyStaysNull(): void
    {
        $reply = str_repeat('é', 280).str_repeat('🙂', 20).str_repeat('a', 300);
        $said = $this->ledger()->add(new LedgerValues('page', $this->aTarget(), 'fr_FR', 'revision', 'done', costUsd: '0.000000', reply: $reply));
        $silent = $this->ledger()->claim(new LedgerValues('page', $this->aTarget(), 'fr_FR', 'revision', 'running', costUsd: '0.000000'));

        self::assertSame(600, mb_strlen($reply));
        self::assertSame($reply, $this->ledger()->find($said)?->values->reply);
        self::assertNotNull($silent);
        self::assertNull($this->ledger()->find($silent)?->values->reply);
    }

    public function testOverwritingWritesTheReplyAndTheChangedSectionsAndCanTakeThemAway(): void
    {
        $target = $this->aTarget();
        $id = $this->ledger()->claim(new LedgerValues('page', $target, 'fr_FR', 'section', 'running', costUsd: '0.000000'));
        self::assertNotNull($id);

        $this->ledger()->overwrite($id, new LedgerValues('page', $target, 'fr_FR', 'section', 'done', costUsd: '0.010000', reply: 'Section réécrite.', changedSections: '["workshops"]'));
        self::assertSame(['Section réécrite.', '["workshops"]'], [$this->ledger()->find($id)?->values->reply, $this->ledger()->find($id)?->values->changedSections]);

        $this->ledger()->overwrite($id, new LedgerValues('page', $target, 'fr_FR', 'section', 'done', costUsd: '0.010000'));
        self::assertSame([null, null], [$this->ledger()->find($id)?->values->reply, $this->ledger()->find($id)?->values->changedSections]);
    }

    public function testTouchingInterruptingRetargetingAndEmptyingThePromptKeepTheReplyAndTheChangedSections(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $running = $this->ledger()->add(new LedgerValues('page', $this->aTarget(), 'fr_FR', 'revision', 'running', costUsd: '0.000000', reply: 'Gardée pendant le tour.', changedSections: '["s1"]'));
        $silent = $this->ledger()->add(new LedgerValues('page', $this->aTarget(), 'fr_FR', 'revision', 'running', costUsd: '0.000000', reply: 'Gardée après l’interruption.', changedSections: '["s1"]'));
        $moved = $this->ledger()->add(new LedgerValues('component', 0, 'fr_FR', 'brief', 'done', costUsd: '0.000000', reply: 'Gardée après le déplacement.', changedSections: '["s1"]'));
        $purged = $this->ledger()->add(new LedgerValues('page', $this->aTarget(), 'fr_FR', 'revision', 'done', prompt: 'Le prompt', costUsd: '0.000000', reply: 'Gardée après la purge.', changedSections: '["s1"]'));
        $component = $this->aTarget();
        self::mockTime('2026-06-01 10:30:00');

        $this->ledger()->touch($running, new LedgerProgress(model: 'm1', inputTokens: 10, outputTokens: 5, cacheReadTokens: 0, cacheWriteTokens: 0, turns: 2, durationMs: 100, costUsd: '0.010000', logId: null));
        $this->ledger()->interruptSilentSince(new \DateTimeImmutable('2026-06-01 10:10:00'), 'page', $this->ledger()->find($silent)?->values->targetId);
        $this->ledger()->retarget([$moved], 'component', 0, $component);
        $this->ledger()->emptyPrompts([$purged]);

        self::assertSame(['Gardée pendant le tour.', '["s1"]'], [$this->ledger()->find($running)?->values->reply, $this->ledger()->find($running)?->values->changedSections]);
        self::assertSame(['interrupted', 'Gardée après l’interruption.', '["s1"]'], [$this->ledger()->find($silent)?->values->status, $this->ledger()->find($silent)?->values->reply, $this->ledger()->find($silent)?->values->changedSections]);
        self::assertSame([$component, 'Gardée après le déplacement.', '["s1"]'], [$this->ledger()->find($moved)?->values->targetId, $this->ledger()->find($moved)?->values->reply, $this->ledger()->find($moved)?->values->changedSections]);
        self::assertSame(['Gardée après la purge.', '["s1"]'], [$this->ledger()->find($purged)?->values->reply, $this->ledger()->find($purged)?->values->changedSections]);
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

    public function testTheKeptPromptsAreTheRowsThatNameALineAndTheOldRowsThatNameNone(): void
    {
        self::mockTime('2030-02-01 08:00:00');
        $old = $this->ledger()->add(new LedgerValues('page', $this->aTarget(), 'fr_FR', 'brief', 'done', prompt: 'Old, no line.', costUsd: '0.000000'));
        $oldWithLine = $this->ledger()->add(new LedgerValues('page', $this->aTarget(), 'fr_FR', 'brief', 'done', prompt: 'Old, a line.', logId: 41, costUsd: '0.000000'));
        $emptied = $this->ledger()->add(new LedgerValues('page', $this->aTarget(), 'fr_FR', 'brief', 'done', prompt: null, logId: 42, costUsd: '0.000000'));
        self::mockTime('2030-02-01 10:00:00');
        $recent = $this->ledger()->add(new LedgerValues('page', $this->aTarget(), 'fr_FR', 'brief', 'done', prompt: 'Recent, no line.', costUsd: '0.000000'));
        $recentWithLine = $this->ledger()->add(new LedgerValues('page', $this->aTarget(), 'fr_FR', 'brief', 'done', prompt: 'Recent, a line.', logId: 43, costUsd: '0.000000'));

        $kept = array_intersect_key($this->ledger()->keptPrompts(new \DateTimeImmutable('2030-02-01 09:00:00')), array_flip([$old, $oldWithLine, $emptied, $recent, $recentWithLine]));
        ksort($kept);

        self::assertSame([$old => null, $oldWithLine => 41, $recentWithLine => 43], $kept, 'A row that names a line is kept whatever its age; one that names none, only once older than the moment; a row without a prompt never.');
    }

    public function testEmptyingPromptsLeavesTheRestOfTheRowAndCountsWhatItEmptied(): void
    {
        self::mockTime('2030-03-01 08:00:00');
        $values = new LedgerValues('page', $this->aTarget(), 'fr_FR', 'brief', 'done', prompt: 'The prompt.', brief: '{"text":"brief"}', logId: 51, costUsd: '0.250000', document: '{"doc":1}');
        $first = $this->ledger()->add($values);
        $second = $this->ledger()->add(new LedgerValues('page', $this->aTarget(), 'fr_FR', 'brief', 'done', prompt: 'Another.', costUsd: '0.000000'));
        $untouched = $this->ledger()->add(new LedgerValues('page', $this->aTarget(), 'fr_FR', 'brief', 'done', prompt: 'Stays.', costUsd: '0.000000'));
        $before = $this->ledger()->find($first);
        self::mockTime('2030-03-01 09:00:00');

        self::assertSame(2, $this->ledger()->emptyPrompts([$first, $second]));
        self::assertSame(0, $this->ledger()->emptyPrompts([$first]), 'A prompt already emptied is not counted again.');
        self::assertSame(0, $this->ledger()->emptyPrompts([]));

        $after = $this->ledger()->find($first);
        self::assertNull($after?->values->prompt);
        self::assertSame(['{"text":"brief"}', '{"doc":1}', 51, '0.250000'], [$after?->values->brief, $after?->values->document, $after?->values->logId, $after?->values->costUsd], 'Only the prompt goes.');
        self::assertEquals([$before?->createdAt, $before?->updatedAt], [$after?->createdAt, $after?->updatedAt], 'The dates stay.');
        self::assertNull($this->ledger()->find($second)?->values->prompt);
        self::assertSame('Stays.', $this->ledger()->find($untouched)?->values->prompt);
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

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

use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerProgress;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Generation\Thread\ThreadTurn;
use OpenStudio\CmsBundle\Tests\Support\InMemoryAdministratorAccess;

/**
 * The contract of the history of the generations, written once and run with each ledger: the read side the content
 * screen shows (the calls made for a target in a language, the latest first and bounded, a row found for its own target
 * only, the brief a target was last written from and the file it came with, a call found dead), and the row a change by
 * hand leaves. Every ordering, filter and bound is proved with two targets, two languages and two types, set so that
 * the wrong answer differs from the right one.
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait GenerationHistoryContract
{
    /** The administrator the history writes the hand changes for. */
    private const int ADMINISTRATOR = 7;

    abstract protected function ledger(): GenerationLedger;

    /** The last target id aTarget() gave. */
    private int $lastTarget = 0;

    public function testAChangeByHandIsRecordedWithTheCallsAndReadBackWithEveryValue(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $target = $this->aTarget();
        $other = $this->aTarget();
        $document = '{"sections":[{"id":"intro","component":"cms:richtext","props":{"html":"<p>Corrigé à la main</p>"}}]}';

        $id = $this->history()->recordManual($target, 'fr_FR', $document, 'Section "intro" edited by hand.');
        $this->history()->recordManual($other, 'fr_FR', '{"sections":[]}', 'Another target.');
        $this->history()->recordManual($target, 'en_US', '{"sections":[]}', 'Another language.');

        $row = $this->history()->find($id, $target, 'fr_FR');
        self::assertNotNull($row);
        self::assertSame($id, $row->id);
        self::assertSame(GenerationTarget::TYPE_PAGE, $row->values->targetType);
        self::assertSame($target->id, $row->values->targetId);
        self::assertSame('fr_FR', $row->values->locale);
        self::assertSame(GenerationHistory::KIND_MANUAL, $row->values->kind);
        self::assertSame(GenerationHistory::STATUS_DONE, $row->values->status);
        self::assertSame('Section "intro" edited by hand.', $row->values->prompt);
        self::assertSame($document, $row->values->document);
        self::assertSame('0.000000', $row->values->costUsd, 'A change by hand costs nothing.');
        self::assertSame(self::ADMINISTRATOR, $row->values->createdBy, 'It is written for the administrator who made it.');
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:00:00'), $row->createdAt);

        $history = $this->history()->history($target, 'fr_FR');
        self::assertCount(1, $history, 'The history of the target in the language holds that row only.');
        self::assertSame($id, $history[0]->id);
    }

    public function testTheHistoryIsTheLatestFirstOfTheTargetInTheLanguageAndStopsAtTheLimit(): void
    {
        $target = $this->aTarget();
        $other = $this->aTarget();
        self::mockTime('2026-06-01 10:00:00');
        $first = $this->ledger()->add($this->values($target, 'fr_FR', 'brief', 'done', 'first'));
        $elsewhere = $this->ledger()->add($this->values($other, 'fr_FR', 'brief', 'done', 'another target'));
        $english = $this->ledger()->add($this->values($target, 'en_US', 'brief', 'done', 'another language'));
        self::mockTime('2026-06-01 10:00:05');
        $second = $this->ledger()->add($this->values($target, 'fr_FR', 'revision', 'failed', 'second'));
        $sameSecond = $this->ledger()->add($this->values($target, 'fr_FR', 'section', 'done', 'second again'));
        self::mockTime('2026-06-01 10:00:09');
        $third = $this->history()->recordManual($target, 'fr_FR', '{"sections":[]}', 'third');
        $component = $this->ledger()->add($this->values($target, 'fr_FR', 'brief', 'done', 'another type', GenerationTarget::TYPE_COMPONENT));

        $all = $this->history()->history($target, 'fr_FR');

        self::assertSame([$third, $sameSecond, $second, $first], array_map(static fn ($row): int => $row->id, $all), 'The latest first, a tie by the id, the rows of the other target, language and type left out.');
        self::assertSame([$third, $sameSecond], array_map(static fn ($row): int => $row->id, $this->history()->history($target, 'fr_FR', 2)), 'The limit keeps the latest.');
        self::assertSame([$english], array_map(static fn ($row): int => $row->id, $this->history()->history($target, 'en_US')));
        self::assertSame([$elsewhere], array_map(static fn ($row): int => $row->id, $this->history()->history($other, 'fr_FR')));
        self::assertSame([$component], array_map(static fn ($row): int => $row->id, $this->history()->history($this->ofType(GenerationTarget::TYPE_COMPONENT, $target), 'fr_FR')));
        self::assertSame([], $this->history()->history($this->aTarget(), 'fr_FR'));
    }

    public function testARowIsFoundForItsOwnTargetLanguageAndTypeOnly(): void
    {
        $target = $this->aTarget();
        $other = $this->aTarget();
        $id = $this->ledger()->add($this->values($target, 'fr_FR', 'brief', 'done', 'mine'));
        $this->ledger()->add($this->values($other, 'fr_FR', 'brief', 'done', 'not mine'));

        self::assertSame('mine', $this->history()->find($id, $target, 'fr_FR')?->values->prompt);
        self::assertNull($this->history()->find($id, $other, 'fr_FR'), 'The id of another target\'s call says nothing here.');
        self::assertNull($this->history()->find($id, $target, 'en_US'), 'Nor does the id of another language\'s call.');
        self::assertNull($this->history()->find($id, $this->ofType(GenerationTarget::TYPE_COMPONENT, $target), 'fr_FR'), 'Nor does the id of another type\'s call.');
        self::assertNull($this->history()->find($id + 100000, $target, 'fr_FR'), 'An unknown row is none.');
    }

    public function testTheLatestBriefIsTheNewestBriefOfTheTargetInTheLanguage(): void
    {
        $target = $this->aTarget();
        $other = $this->aTarget();
        self::assertNull($this->history()->latestBrief($this->aTarget(), 'fr_FR'), 'No call yet, no brief.');

        self::mockTime('2026-06-01 10:00:00');
        $this->ledger()->add($this->values($target, 'fr_FR', GenerationRequest::KIND_BRIEF, 'done', 'p', brief: '{"text":"Le premier brief","tone":"chaleureux","audience":"les acheteurs"}'));
        $this->ledger()->add($this->values($target, 'en_US', GenerationRequest::KIND_BRIEF, 'done', 'p', brief: '{"text":"The english brief"}'));
        $this->ledger()->add($this->values($other, 'fr_FR', GenerationRequest::KIND_BRIEF, 'done', 'p', brief: '{"text":"Le brief d\'une autre page"}'));
        self::mockTime('2026-06-01 10:00:05');
        $this->ledger()->add($this->values($target, 'fr_FR', GenerationRequest::KIND_REVISION, 'done', 'p', brief: '{"text":"Une demande de changement"}'));

        $brief = $this->history()->latestBrief($target, 'fr_FR');
        self::assertNotNull($brief);
        self::assertSame('Le premier brief', $brief->text, 'A change request is not a brief.');
        self::assertSame('chaleureux', $brief->tone);
        self::assertSame('les acheteurs', $brief->audience);
        self::assertSame('The english brief', $this->history()->latestBrief($target, 'en_US')?->text);
        self::assertSame("Le brief d'une autre page", $this->history()->latestBrief($other, 'fr_FR')?->text);

        self::mockTime('2026-06-01 10:00:09');
        $this->ledger()->add($this->values($target, 'fr_FR', GenerationRequest::KIND_BRIEF, 'done', 'p', brief: '{"text":"Le second brief"}'));
        $second = $this->history()->latestBrief($target, 'fr_FR');
        self::assertSame('Le second brief', $second?->text, 'The newest brief wins.');
        self::assertNull($second->tone);
        self::assertNull($second->audience);

        self::mockTime('2026-06-01 10:00:12');
        $this->ledger()->add($this->values($target, 'fr_FR', GenerationRequest::KIND_BRIEF, 'done', 'p', brief: '{"text":"   "}'));
        self::assertNull($this->history()->latestBrief($target, 'fr_FR'), 'A newest brief without a text is none: the screen starts blank rather than from an older one.');
    }

    public function testTheFileTheLatestBriefCameWithIsItsNameAndLength(): void
    {
        $target = $this->aTarget();
        $other = $this->aTarget();
        self::assertNull($this->history()->latestBriefReference($target, 'fr_FR'));

        self::mockTime('2026-06-01 10:00:00');
        $this->ledger()->add($this->values($target, 'fr_FR', GenerationRequest::KIND_BRIEF, 'done', 'p', brief: '{"text":"B","reference":{"name":"fiche.pdf","length":1234,"fingerprint":"abc"}}'));
        $this->ledger()->add($this->values($other, 'fr_FR', GenerationRequest::KIND_BRIEF, 'done', 'p', brief: '{"text":"B","reference":{"name":"autre.pdf","length":9,"fingerprint":"abc"}}'));
        $this->ledger()->add($this->values($target, 'en_US', GenerationRequest::KIND_BRIEF, 'done', 'p', brief: '{"text":"B"}'));

        self::assertSame(['name' => 'fiche.pdf', 'length' => 1234], $this->history()->latestBriefReference($target, 'fr_FR'), 'The fingerprint is not given back.');
        self::assertSame(['name' => 'autre.pdf', 'length' => 9], $this->history()->latestBriefReference($other, 'fr_FR'));
        self::assertNull($this->history()->latestBriefReference($target, 'en_US'), 'A brief without a file.');

        foreach ([
            'no name' => '{"text":"B","reference":{"length":5}}',
            'an empty name' => '{"text":"B","reference":{"name":"","length":5}}',
            'a length that is not a number' => '{"text":"B","reference":{"name":"x.pdf","length":"5"}}',
            'no length' => '{"text":"B","reference":{"name":"x.pdf"}}',
            'a reference that is not an object' => '{"text":"B","reference":"x.pdf"}',
            'no text to the brief' => '{"text":"","reference":{"name":"x.pdf","length":5}}',
        ] as $why => $brief) {
            $kept = $this->aTarget();
            $this->ledger()->add($this->values($kept, 'fr_FR', GenerationRequest::KIND_BRIEF, 'done', 'p', brief: $brief));

            self::assertNull($this->history()->latestBriefReference($kept, 'fr_FR'), $why);
        }
    }

    public function testACallSilentForTooLongIsInterruptedWhenTheHistoryOrARowIsRead(): void
    {
        $target = $this->aTarget();
        $other = $this->aTarget();
        self::mockTime('2026-06-01 10:00:00');
        $silent = $this->ledger()->add($this->values($target, 'fr_FR', 'brief', 'running', 'silent'));
        $english = $this->ledger()->add($this->values($target, 'en_US', 'brief', 'running', 'another language'));
        $elsewhere = $this->ledger()->add($this->values($other, 'fr_FR', 'brief', 'running', 'another target'));
        $alive = $this->ledger()->add($this->values($target, 'de_DE', 'brief', 'running', 'alive'));
        $done = $this->ledger()->add($this->values($target, 'fr_FR', 'revision', 'done', 'finished'));

        self::mockTime(date('Y-m-d H:i:s', strtotime('2026-06-01 10:00:00') + GenerationHistory::STALE_AFTER + 60));
        $this->ledger()->touch($alive, new LedgerProgress('m', 1, 1, 0, 0, 1, 10, '0.000000', null));

        self::assertSame(GenerationHistory::STATUS_RUNNING, $this->storedStatus($silent), 'Nothing reads the ledger yet: nothing has found it dead.');

        $history = $this->history()->history($target, 'fr_FR');
        self::assertSame(GenerationHistory::STATUS_INTERRUPTED, $this->statusOf($history, $silent), 'Reading the history finds the silent call dead.');
        self::assertSame(GenerationHistory::STATUS_DONE, $this->statusOf($history, $done), 'A finished call stays as it ended.');
        self::assertSame(GenerationHistory::STATUS_RUNNING, $this->storedStatus($english), 'Another language is not looked at.');
        self::assertSame(GenerationHistory::STATUS_RUNNING, $this->storedStatus($elsewhere), 'Nor is another target.');

        self::assertSame(GenerationHistory::STATUS_INTERRUPTED, $this->history()->find($english, $target, 'en_US')?->values->status, 'Finding a row of a language finds that language\'s silent call dead.');
        self::assertSame(GenerationHistory::STATUS_RUNNING, $this->storedStatus($elsewhere));

        $this->history()->interruptStale(GenerationTarget::TYPE_PAGE, $target->id);
        self::assertSame(GenerationHistory::STATUS_RUNNING, $this->storedStatus($alive), 'A call touched since is alive.');
        self::assertSame(GenerationHistory::STATUS_RUNNING, $this->storedStatus($elsewhere), 'One target of the type only.');

        $this->history()->interruptStale(GenerationTarget::TYPE_PAGE);
        self::assertSame(GenerationHistory::STATUS_INTERRUPTED, $this->storedStatus($elsewhere), 'Without a target, every target of the type.');
        self::assertSame(GenerationHistory::STATUS_RUNNING, $this->storedStatus($alive), 'Still alive.');
    }

    public function testWhatARowKeepsOfAWebPageAToolAndWhatWasLeftOutIsReadBack(): void
    {
        $target = $this->aTarget();
        $id = $this->ledger()->add($this->values($target, 'fr_FR', 'brief', 'done', 'p', webPages: '[{"url":"https://example.com/a","error":null,"tokens":120},{"url":"https://example.com/b","error":"timeout","tokens":null}]', leftOut: '["une photo","un tarif"]', tools: '{"read_url":2,"search_pages":1,"planted":"3"}'));
        $bare = $this->ledger()->add($this->values($this->aTarget(), 'fr_FR', 'brief', 'done', 'p'));
        $broken = $this->ledger()->add($this->values($this->aTarget(), 'fr_FR', 'brief', 'done', 'p', webPages: 'not json', leftOut: '{"a":', tools: '[1'));

        $row = $this->ledger()->find($id);
        self::assertNotNull($row);
        self::assertCount(2, GenerationHistory::webPagesOf($row));
        self::assertSame('https://example.com/a', GenerationHistory::webPagesOf($row)[0]->url);
        self::assertSame(120, GenerationHistory::webPagesOf($row)[0]->tokens);
        self::assertSame('timeout', GenerationHistory::webPagesOf($row)[1]->errorCode);
        self::assertSame(['une photo', 'un tarif'], GenerationHistory::leftOutOf($row));
        self::assertSame(['read_url' => 2, 'search_pages' => 1], GenerationHistory::toolsOf($row));

        foreach ([$bare, $broken] as $empty) {
            $row = $this->ledger()->find($empty);
            self::assertNotNull($row);
            self::assertSame([], GenerationHistory::webPagesOf($row));
            self::assertSame([], GenerationHistory::leftOutOf($row));
            self::assertSame([], GenerationHistory::toolsOf($row));
        }
    }

    public function testTheThreadIsTheTurnsSinceTheLatestBriefThatWroteOldestFirst(): void
    {
        $target = $this->aTarget();
        $other = $this->aTarget();
        self::mockTime('2026-06-01 09:00:00');
        $this->ledger()->add($this->turn($target, 'fr_FR', 'brief', 'done', 'An older brief'));
        $this->ledger()->add($this->turn($target, 'fr_FR', 'revision', 'done', 'A change of the older thread'));
        self::mockTime('2026-06-01 10:00:00');
        $brief = $this->ledger()->add($this->turn($target, 'fr_FR', 'brief', 'done', 'The brief'));
        $this->ledger()->add($this->turn($target, 'en_US', 'revision', 'done', 'Another language'));
        $this->ledger()->add($this->turn($other, 'fr_FR', 'revision', 'done', 'Another target'));
        $this->ledger()->add($this->turn($this->ofType(GenerationTarget::TYPE_COMPONENT, $target), 'fr_FR', 'revision', 'done', 'Another type'));
        self::mockTime('2026-06-01 10:05:00');
        $change = $this->ledger()->add($this->turn($target, 'fr_FR', 'revision', 'done', 'Shorter'));
        $sameSecond = $this->history()->recordManual($target, 'fr_FR', '{"sections":[]}', 'Section "faq" edited by hand.');
        self::mockTime('2026-06-01 10:06:00');
        $this->ledger()->add($this->turn($target, 'fr_FR', GenerationRequest::KIND_TRANSLATION, 'done', null));
        $this->ledger()->add($this->turn($target, 'fr_FR', GenerationRequest::KIND_TEXT, 'done', 'A text of a field'));
        $section = $this->ledger()->add($this->turn($target, 'fr_FR', 'section', 'refused', 'Three workshops'));
        $failedBrief = $this->ledger()->add($this->turn($target, 'fr_FR', 'brief', 'failed', 'A brief that wrote nothing'));
        $running = $this->ledger()->add($this->turn($target, 'fr_FR', 'brief', 'running', 'A brief still running'));

        $thread = $this->history()->thread($target, 'fr_FR');

        self::assertSame([$brief, $change, $sameSecond, $section, $failedBrief, $running], $this->ids($thread->turns), 'Oldest first, a tie by the id; a brief that wrote nothing opens no thread; translations, texts, other languages, targets and types left out.');
        self::assertFalse($thread->startsEarlier);
        self::assertSame([], $this->history()->thread($this->aTarget(), 'fr_FR')->turns);
        self::assertTrue($this->history()->thread($this->aTarget(), 'fr_FR')->isEmpty());
    }

    public function testATurnSaysWhatWasAskedRepliedLeftOutAndChanged(): void
    {
        $target = $this->aTarget();
        self::mockTime('2026-06-01 10:00:00');
        $brief = $this->ledger()->add($this->turn($target, 'fr_FR', 'brief', 'done', 'Présenter l’atelier', reply: 'J’ai écrit six sections.', changedSections: '["intro","courses"]', leftOut: '["Les horaires"]'));
        $section = $this->ledger()->add($this->turn($target, 'fr_FR', 'section', 'done', 'Trois stages', askedSection: 'workshops', changedSections: '["workshops"]'));
        $silent = $this->ledger()->add($this->turn($target, 'fr_FR', 'revision', 'failed', 'Des tarifs en tableau'));
        $byHand = $this->history()->recordManual($target, 'fr_FR', '{"sections":[]}', 'Section "prices" edited by hand.', ['prices']);

        $turns = $this->byId($this->history()->thread($target, 'fr_FR')->turns);

        self::assertSame(['Présenter l’atelier', null, 'J’ai écrit six sections.', ['intro', 'courses'], ['Les horaires'], false, null], $this->said($turns[$brief]));
        self::assertSame(['Trois stages', 'workshops', null, ['workshops'], [], false, null], $this->said($turns[$section]));
        self::assertSame(['Des tarifs en tableau', null, null, [], [], false, null], $this->said($turns[$silent]), 'A call that wrote nothing has no reply and changed nothing.');
        self::assertSame([null, null, null, ['prices'], [], true, 'Section "prices" edited by hand.'], $this->said($turns[$byHand]), 'A change by hand asked nothing: its note says what was done, and the section it changed.');
        self::assertSame(self::ADMINISTRATOR, $turns[$byHand]->entry->values->createdBy, 'A turn is signed.');
    }

    public function testWithoutABriefThatWroteTheThreadIsEveryTurnReadAndSaysWhenItStartsEarlier(): void
    {
        $target = $this->aTarget();
        self::mockTime('2026-06-01 10:00:00');
        $first = $this->ledger()->add($this->turn($target, 'fr_FR', 'revision', 'done', 'First'));
        $second = $this->ledger()->add($this->turn($target, 'fr_FR', 'brief', 'refused', 'A brief refused'));
        $third = $this->ledger()->add($this->turn($target, 'fr_FR', 'section', 'done', 'Third', askedSection: 'faq'));

        $whole = $this->history()->thread($target, 'fr_FR');
        $bounded = $this->history()->thread($target, 'fr_FR', 2);

        self::assertSame([$first, $second, $third], $this->ids($whole->turns));
        self::assertFalse($whole->startsEarlier, 'Every row was read.');
        self::assertSame([$second, $third], $this->ids($bounded->turns), 'The bound keeps the latest turns.');
        self::assertTrue($bounded->startsEarlier);
    }

    public function testAThreadReadFindsACallSilentForTooLong(): void
    {
        $target = $this->aTarget();
        self::mockTime('2026-06-01 10:00:00');
        $running = $this->ledger()->add($this->turn($target, 'fr_FR', 'revision', 'running', 'Long'));
        self::mockTime('2026-06-01 10:31:00');

        $turns = $this->history()->thread($target, 'fr_FR')->turns;

        self::assertSame([GenerationHistory::STATUS_INTERRUPTED], array_map(static fn (ThreadTurn $turn): string => $turn->entry->values->status, $turns));
        self::assertSame(GenerationHistory::STATUS_INTERRUPTED, $this->storedStatus($running));
    }

    private function turn(GenerationTarget $target, string $locale, string $kind, string $status, ?string $asked, ?string $askedSection = null, ?string $reply = null, ?string $changedSections = null, ?string $leftOut = null): LedgerValues
    {
        $brief = null === $asked ? null : json_encode(array_filter(['text' => $asked, 'tone' => null, 'audience' => null, 'section' => $askedSection], static fn (?string $value): bool => null !== $value), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);

        return new LedgerValues($target->type, $target->id, $locale, $kind, $status, prompt: 'The prompt', brief: $brief, costUsd: '0.000000', leftOut: $leftOut, createdBy: self::ADMINISTRATOR, reply: $reply, changedSections: $changedSections);
    }

    /**
     * @param list<ThreadTurn> $turns
     *
     * @return list<int>
     */
    private function ids(array $turns): array
    {
        return array_map(static fn (ThreadTurn $turn): int => $turn->entry->id, $turns);
    }

    /**
     * @param list<ThreadTurn> $turns
     *
     * @return array<int, ThreadTurn>
     */
    private function byId(array $turns): array
    {
        return array_combine($this->ids($turns), $turns);
    }

    /**
     * @return array{string|null, string|null, string|null, list<string>, list<string>, bool, string|null}
     */
    private function said(ThreadTurn $turn): array
    {
        return [$turn->request, $turn->askedSection, $turn->reply(), $turn->changedSections, $turn->leftOut, $turn->isByHand(), $turn->note()];
    }

    private function history(): GenerationHistory
    {
        return new GenerationHistory(new InMemoryAdministratorAccess(self::ADMINISTRATOR), $this->ledger());
    }

    private function aTarget(): GenerationTarget
    {
        if (0 === $this->lastTarget) {
            $this->lastTarget = random_int(1000000, 1900000000);
        }

        return GenerationTarget::field(GenerationTarget::TYPE_PAGE, ++$this->lastTarget, 'A page', 'fr_FR');
    }

    private function ofType(string $type, GenerationTarget $target): GenerationTarget
    {
        return GenerationTarget::field($type, $target->id, 'A component', 'fr_FR');
    }

    private function values(GenerationTarget $target, string $locale, string $kind, string $status, string $prompt, string $type = GenerationTarget::TYPE_PAGE, ?string $brief = null, ?string $webPages = null, ?string $leftOut = null, ?string $tools = null): LedgerValues
    {
        return new LedgerValues($type, $target->id, $locale, $kind, $status, prompt: $prompt, brief: $brief, costUsd: '0.000000', webPages: $webPages, leftOut: $leftOut, tools: $tools);
    }

    private function storedStatus(int $id): ?string
    {
        return $this->ledger()->find($id)?->values->status;
    }

    /**
     * @param list<LedgerEntry> $rows
     */
    private function statusOf(array $rows, int $id): ?string
    {
        foreach ($rows as $row) {
            if ($row->id === $id) {
                return $row->values->status;
            }
        }

        return null;
    }
}

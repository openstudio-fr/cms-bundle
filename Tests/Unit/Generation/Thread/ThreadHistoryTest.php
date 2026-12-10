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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation\Thread;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayMessage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\MessageRole;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Generation\Thread\GenerationThread;
use OpenStudio\CmsBundle\Generation\Thread\ThreadHistory;
use OpenStudio\CmsBundle\Generation\Thread\ThreadTurn;
use PHPUnit\Framework\TestCase;

/**
 * The past turns of a thread as the model reads them: requests and replies, oldest first, bounded (ADR 23).
 */
final class ThreadHistoryTest extends TestCase
{
    private int $id = 0;

    public function testEachRequestIsAUserMessageAndItsReplyAnAssistantMessageOldestFirst(): void
    {
        $messages = ThreadHistory::messages(new GenerationThread([
            $this->turn('brief', 'done', 'Présenter l’atelier', reply: 'J’ai écrit quatre sections.'),
            $this->turn('section', 'done', 'Trois stages', section: 'workshops', reply: 'La section liste trois stages.'),
            $this->turn('revision', 'done', 'Plus court'),
        ], false));

        self::assertSame([
            ['user', "The brief of the page:\n\nPrésenter l’atelier"],
            ['assistant', 'J’ai écrit quatre sections.'],
            ['user', "About the section `workshops`:\n\nTrois stages"],
            ['assistant', 'La section liste trois stages.'],
            ['user', 'Plus court'],
            ['assistant', ThreadHistory::DONE],
        ], self::said($messages), 'A turn done without a reply is sent with a stand-in: the gateway refuses an empty assistant message.');
    }

    public function testAChangeByHandAndACallStillRunningAreNotSentAndACallThatWroteNothingSaysSo(): void
    {
        $messages = ThreadHistory::messages(new GenerationThread([
            $this->turn('brief', 'done', 'Présenter l’atelier'),
            $this->turn('manual', 'done', null),
            $this->turn('revision', 'failed', 'Des tarifs en tableau', reply: 'Jamais lu.'),
            $this->turn('revision', 'refused', 'Autre chose'),
            $this->turn('revision', 'running', 'En cours'),
        ], false));

        self::assertSame([
            ['user', "The brief of the page:\n\nPrésenter l’atelier"],
            ['assistant', ThreadHistory::DONE],
            ['user', 'Des tarifs en tableau'],
            ['assistant', ThreadHistory::NOTHING_WRITTEN],
            ['user', 'Autre chose'],
            ['assistant', ThreadHistory::NOTHING_WRITTEN],
        ], self::said($messages));
    }

    public function testTheMostRecentTurnsAreKeptUpToTheBoundOfTurns(): void
    {
        $turns = [];

        for ($turn = 1; $turn <= ThreadHistory::TURNS + 2; ++$turn) {
            $turns[] = $this->turn('revision', 'done', 'Demande '.$turn, reply: 'Réponse '.$turn);
        }

        $messages = self::said(ThreadHistory::messages(new GenerationThread($turns, false)));

        self::assertCount(2 * ThreadHistory::TURNS, $messages);
        self::assertSame(['user', 'Demande 3'], $messages[0], 'The two oldest are left out.');
        self::assertSame(['assistant', 'Réponse '.(ThreadHistory::TURNS + 2)], $messages[\count($messages) - 1]);
    }

    public function testTheMostRecentWholeTurnsAreKeptUpToTheBoundOfCharacters(): void
    {
        $third = str_repeat('c', 2000);
        $messages = self::said(ThreadHistory::messages(new GenerationThread([
            $this->turn('brief', 'done', str_repeat('a', 2000), reply: 'Un.'),
            $this->turn('revision', 'done', str_repeat('b', 2000), reply: 'Deux.'),
            $this->turn('revision', 'done', $third, reply: 'Trois.'),
        ], false)));

        self::assertSame([['user', str_repeat('b', 2000)], ['assistant', 'Deux.'], ['user', $third], ['assistant', 'Trois.']], $messages, 'The brief no longer fits whole: it is left out, never cut.');
    }

    public function testTheMostRecentTurnAloneOverTheBoundIsCutToFit(): void
    {
        $messages = self::said(ThreadHistory::messages(new GenerationThread([
            $this->turn('revision', 'done', 'Avant', reply: 'Fait.'),
            $this->turn('revision', 'done', str_repeat('é', ThreadHistory::CHARACTERS + 10), reply: 'Fait aussi.'),
        ], false)));

        self::assertCount(2, $messages, 'Nothing older fits beside it.');
        self::assertSame(ThreadHistory::CHARACTERS, mb_strlen($messages[0][1]) + mb_strlen($messages[1][1]));
        self::assertStringEndsWith('é…', $messages[0][1]);
    }

    public function testAnEmptyThreadSendsNothing(): void
    {
        self::assertSame([], ThreadHistory::messages(new GenerationThread([], false)));
    }

    private function turn(string $kind, string $status, ?string $request, ?string $section = null, ?string $reply = null): ThreadTurn
    {
        $values = new LedgerValues('page', 7, 'fr_FR', $kind, $status, reply: $reply);

        return new ThreadTurn(new LedgerEntry(++$this->id, $values, null, null), $request, $section, [], []);
    }

    /**
     * @param list<GatewayMessage> $messages
     *
     * @return list<array{string, string}>
     */
    private static function said(array $messages): array
    {
        return array_map(static fn (GatewayMessage $message): array => [MessageRole::User === $message->role ? 'user' : (MessageRole::Assistant === $message->role ? 'assistant' : 'other'), $message->content], $messages);
    }
}

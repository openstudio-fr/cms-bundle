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

namespace OpenStudio\CmsBundle\Generation\Thread;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayMessage;
use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Generation\GenerationRequest;

/**
 * The past turns of a thread as the model reads them before the request of the turn (ADR 23): each request as a user
 * message, what the model replied as an assistant message, oldest first. Changes made by hand are not requests and
 * are not sent; past drafts never are: the draft of the request is the state of the page.
 *
 * Bounded: the most recent turns, TURNS at most and CHARACTERS at most in all. A turn that does not fit whole ends
 * the history, except the most recent one, whose request is cut to fit rather than leave the model without it.
 */
final class ThreadHistory
{
    public const int TURNS = 10;

    public const int CHARACTERS = 6000;

    /** What stands in for a turn done with no reply: the gateway refuses an empty assistant message. */
    public const string DONE = 'Done: the draft was written as asked.';

    /** What stands in for a turn that wrote nothing (refused, failed, interrupted). */
    public const string NOTHING_WRITTEN = 'Nothing was written for this request: it did not go through.';

    /**
     * @return list<GatewayMessage> oldest first, a user message then an assistant message for each turn
     */
    public static function messages(GenerationThread $thread): array
    {
        $kept = [];
        $left = self::CHARACTERS;

        foreach (array_reverse($thread->turns) as $turn) {
            if (\count($kept) >= self::TURNS) {
                break;
            }

            if ($turn->isByHand() || null === $turn->request || GenerationHistory::STATUS_RUNNING === $turn->entry->values->status) {
                continue;
            }

            $request = self::asked($turn);
            $reply = self::replied($turn);
            $length = mb_strlen($request) + mb_strlen($reply);

            if ($length > $left) {
                if ([] !== $kept) {
                    break;
                }

                $request = mb_substr($request, 0, max(0, $left - mb_strlen($reply) - 1)).'…';
            }

            $left -= mb_strlen($request) + mb_strlen($reply);
            $kept[] = [GatewayMessage::user($request), GatewayMessage::assistant($reply)];
        }

        return array_merge(...array_reverse($kept));
    }

    private static function asked(ThreadTurn $turn): string
    {
        $request = (string) $turn->request;

        return match (true) {
            GenerationRequest::KIND_BRIEF === $turn->entry->values->kind => "The brief of the page:\n\n".$request,
            null !== $turn->askedSection => \sprintf("About the section `%s`:\n\n%s", $turn->askedSection, $request),
            default => $request,
        };
    }

    private static function replied(ThreadTurn $turn): string
    {
        if (GenerationHistory::STATUS_DONE !== $turn->entry->values->status) {
            return self::NOTHING_WRITTEN;
        }

        $reply = trim((string) $turn->reply());

        return '' === $reply ? self::DONE : $reply;
    }
}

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

namespace OpenStudio\CmsBundle\Generation\Admin;

use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;
use OpenStudio\CmsBundle\Generation\Thread\ThreadTurn;
use OpenStudio\CmsBundle\Generation\WebPageRead;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Security\AdministratorNames;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The thread of the content screen (ADR 23), as its template reads it: each
 * turn with its author, what was asked, what came of it and the sections it
 * changed, oldest first.
 */
final readonly class ThreadView
{
    public function __construct(
        private GenerationHistory $history,
        private AdministratorNames $names,
        private TranslatorInterface $translator,
        private CostWording $costs,
    ) {
    }

    /**
     * @param array<string, string> $sectionNames what the screen calls each section of the draft, by id
     *
     * @return array{turns: list<array<string, mixed>>, starts_earlier: bool, opened_by_brief: bool, asks: int}
     */
    public function of(GenerationTarget $target, string $locale, array $sectionNames): array
    {
        $thread = $this->history->thread($target, $locale);
        $turns = array_map(fn (ThreadTurn $turn): array => $this->turn($turn, $sectionNames), $thread->turns);
        $first = $thread->turns[0] ?? null;

        return [
            'turns' => $turns,
            'starts_earlier' => $thread->startsEarlier,
            'opened_by_brief' => null !== $first && GenerationRequest::KIND_BRIEF === $first->entry->values->kind && GenerationHistory::STATUS_DONE === $first->entry->values->status,
            'asks' => \count(array_filter($thread->turns, static fn (ThreadTurn $turn): bool => !$turn->isByHand())),
        ];
    }

    /** The name a turn of this administrator is signed with. */
    public function nameOf(?int $administratorId): ?string
    {
        return $this->names->displayName($administratorId);
    }

    /**
     * @param array<string, string> $sectionNames
     *
     * @return array<string, mixed>
     */
    private function turn(ThreadTurn $turn, array $sectionNames): array
    {
        $values = $turn->entry->values;
        $brief = GenerationRequest::KIND_BRIEF === $values->kind ? self::briefOf($turn->entry) : [];
        $named = static fn (string $id): array => ['id' => $id, 'name' => $sectionNames[$id] ?? $id, 'present' => isset($sectionNames[$id])];

        return [
            'id' => $turn->entry->id,
            'kind' => (string) $values->kind,
            'by_hand' => $turn->isByHand(),
            'author' => $this->names->displayName($values->createdBy),
            'date' => $turn->entry->createdAt,
            'request' => $turn->request,
            'tone' => $brief['tone'] ?? null,
            'audience' => $brief['audience'] ?? null,
            'file' => $brief['file'] ?? null,
            'section' => null === $turn->askedSection ? null : $named($turn->askedSection),
            'status' => (string) $values->status,
            'done' => GenerationHistory::STATUS_DONE === $values->status,
            'running' => GenerationHistory::STATUS_RUNNING === $values->status,
            'reply' => $turn->reply(),
            'outcome' => $this->outcome($turn->entry),
            'changed' => array_map($named, $turn->changedSections),
            'left_out' => $turn->leftOut,
            'figures' => $turn->isByHand() ? '' : $this->costs->figures((int) $values->turns, number_format(((int) $values->durationMs) / 1000, 1, '.', ''), (float) $values->costUsd),
            'details' => $this->details($turn->entry),
            'error' => $values->error,
            'pages' => array_map(fn (WebPageRead $page): array => [
                'url' => $page->url,
                'read' => $page->wasRead(),
                'error' => null === $page->errorCode ? null : $this->readFailureLabel($page->errorCode).(null === $page->detail ? '' : ': '.$page->detail),
                'tokens' => $page->tokens,
            ], GenerationHistory::webPagesOf($turn->entry)),
        ];
    }

    /**
     * The tone, the audience and the file of a brief, as the ledger kept them.
     *
     * @return array{tone?: string, audience?: string, file?: array{name: string, length: int}}
     */
    private static function briefOf(LedgerEntry $row): array
    {
        $json = null === $row->values->brief ? null : json_decode($row->values->brief, true);

        if (!\is_array($json)) {
            return [];
        }

        $brief = [];

        foreach (['tone', 'audience'] as $key) {
            if (\is_string($json[$key] ?? null) && '' !== trim($json[$key])) {
                $brief[$key] = $json[$key];
            }
        }

        $reference = $json['reference'] ?? null;

        if (\is_array($reference) && \is_string($reference['name'] ?? null) && '' !== $reference['name'] && \is_int($reference['length'] ?? null)) {
            $brief['file'] = ['name' => $reference['name'], 'length' => $reference['length']];
        }

        return $brief;
    }

    /**
     * Why a turn wrote nothing, in one sentence; null for a turn that wrote
     * the draft, a change by hand, or a turn still running.
     */
    private function outcome(LedgerEntry $row): ?string
    {
        if (GenerationHistory::KIND_MANUAL === $row->values->kind) {
            return null;
        }

        $message = match ($row->values->status) {
            GenerationHistory::STATUS_DONE, GenerationHistory::STATUS_RUNNING => null,
            GenerationHistory::STATUS_REFUSED => null === $row->values->stopReason
                ? 'A check of the site stopped this request. Nothing was changed.'
                : 'The model declined to write this. Nothing was changed: reword the request.',
            GenerationHistory::STATUS_INVALID => 'The model answered with a document the site cannot store, twice. Nothing was changed.',
            GenerationHistory::STATUS_INTERRUPTED => 'The request was interrupted before it ended. Nothing was changed.',
            default => 'The request failed. Nothing was changed.',
        };

        return null === $message ? null : $this->translator->trans($message, [], TranslationDomain::NAME);
    }

    /**
     * Why a web page was not read, in words: the code is for the ledger and the model.
     */
    private function readFailureLabel(string $code): string
    {
        return $this->translator->trans(match ($code) {
            'invalid_url' => 'The address is not valid',
            'url_not_allowed' => 'The address is not allowed',
            'blocked_address' => 'The address points to a private network',
            'url_not_accessible' => 'The page could not be reached',
            'unsupported_content_type' => 'This type of file cannot be read',
            'empty_page' => 'The page has no text',
            'too_many_redirects' => 'Too many redirects',
            'unreadable_pdf' => 'The PDF could not be read (damaged, protected or too large)',
            default => $code,
        }, [], TranslationDomain::NAME);
    }

    /**
     * What a call needed, on one line: "2 corrections, 1 retry, read_url ×2,
     * effort high" (the effort only when the call asked for one). Empty for a call that needed nothing of the kind.
     */
    private function details(LedgerEntry $row): string
    {
        $parts = [];

        if ((int) $row->values->corrections > 0) {
            $parts[] = $this->translator->trans('%count% correction(s)', ['%count%' => (int) $row->values->corrections], TranslationDomain::NAME);
        }

        if ((int) $row->values->retries > 0) {
            $parts[] = $this->translator->trans('%count% retry(ies)', ['%count%' => (int) $row->values->retries], TranslationDomain::NAME);
        }

        foreach (GenerationHistory::toolsOf($row) as $name => $count) {
            $parts[] = $count > 1 ? $name.' ×'.$count : $name;
        }

        if (null !== $row->values->effort && '' !== $row->values->effort) {
            $parts[] = $this->translator->trans('effort %effort%', ['%effort%' => $row->values->effort], TranslationDomain::NAME);
        }

        return implode(', ', $parts);
    }
}

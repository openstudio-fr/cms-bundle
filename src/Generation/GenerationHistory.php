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

namespace OpenStudio\CmsBundle\Generation;

use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Generation\Thread\ChangedSections;
use OpenStudio\CmsBundle\Generation\Thread\GenerationThread;
use OpenStudio\CmsBundle\Generation\Thread\ThreadTurn;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use Symfony\Component\Clock\Clock;

/**
 * The read side of the ledger of the generations, and the change made by hand, on the ledger of the host: what the
 * content screen shows (the calls made for a page in a language, the brief it was last written from, a row by its id)
 * and the row a change by hand leaves so the history reads in order. Nothing here needs a generator: a host without one
 * still has a history, made of its hand changes. The write side of the calls (`record`, `claim`…) stays with the
 * generator, which delegates its reads here.
 */
final readonly class GenerationHistory
{
    public const string STATUS_DONE = 'done';
    public const string STATUS_REFUSED = 'refused';
    public const string STATUS_INVALID = 'invalid';
    public const string STATUS_FAILED = 'failed';

    /** A call that started and has not ended: written before the first request to the model. */
    public const string STATUS_RUNNING = 'running';

    /** A running call nobody touched for STALE_AFTER seconds: the process died, the call has no other outcome. */
    public const string STATUS_INTERRUPTED = 'interrupted';

    /** A running call touches its row at every turn; one silent for this long (30 minutes) is read as dead. */
    public const int STALE_AFTER = 1800;

    /** A change made by hand, recorded with the calls so the history reads in order. */
    public const string KIND_MANUAL = 'manual';

    /** The rows read for a thread at most: a longer thread shows its latest turns and says it starts earlier. */
    public const int THREAD_ROWS = 200;

    /** The kinds of row a thread is made of: translations and texts of a field are not turns. */
    private const array THREAD_KINDS = [GenerationRequest::KIND_BRIEF, GenerationRequest::KIND_REVISION, GenerationRequest::KIND_SECTION, self::KIND_MANUAL];

    public function __construct(
        private AdministratorAccess $access,
        private GenerationLedger $ledger,
    ) {
    }

    /**
     * What a call needed beyond its outcome, as the row kept it.
     *
     * @return array<string, int>
     */
    public static function toolsOf(LedgerEntry $row): array
    {
        $json = (string) $row->values->tools;

        if ('' === $json) {
            return [];
        }

        try {
            $counts = json_decode($json, true, 2, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return \is_array($counts) ? array_map('intval', array_filter($counts, 'is_int')) : [];
    }

    /**
     * What the answer of a call said the page leaves out of the brief. A row
     * written before the column, or by a call that left nothing out, holds
     * nothing.
     *
     * @return list<string>
     */
    public static function leftOutOf(LedgerEntry $row): array
    {
        $json = (string) $row->values->leftOut;

        if ('' === $json) {
            return [];
        }

        try {
            $sentences = json_decode($json, true, 2, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return \is_array($sentences) ? array_values(array_filter($sentences, 'is_string')) : [];
    }

    /**
     * The ids of the sections a turn changed, as the server worked them out
     * when it wrote the row. A row written before the column holds none.
     *
     * @return list<string>
     */
    public static function changedSectionsOf(LedgerEntry $row): array
    {
        $json = (string) $row->values->changedSections;

        if ('' === $json) {
            return [];
        }

        try {
            $ids = json_decode($json, true, 2, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return \is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [];
    }

    /**
     * The web pages a call read, as it recorded them. A row written before
     * the column, or by a call that read none, holds none.
     *
     * @return list<WebPageRead>
     */
    public static function webPagesOf(LedgerEntry $row): array
    {
        $json = (string) $row->values->webPages;

        if ('' === $json) {
            return [];
        }

        try {
            $rows = json_decode($json, true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return \is_array($rows) ? array_values(array_map(static fn (mixed $page): WebPageRead => WebPageRead::fromArray(\is_array($page) ? $page : []), $rows)) : [];
    }

    /**
     * A change made by hand on the document: no call, no cost, and a row all
     * the same, so the history reads in order and the next request starts
     * from the corrected text.
     *
     * @param list<string> $changedSections the ids of the sections the change touched (Thread\ChangedSections)
     */
    public function recordManual(GenerationTarget $target, string $locale, string $document, string $note, array $changedSections = []): int
    {
        return $this->ledger->add(new LedgerValues(
            targetType: $target->type,
            targetId: $target->id,
            locale: $locale,
            kind: self::KIND_MANUAL,
            status: self::STATUS_DONE,
            prompt: $note,
            costUsd: '0.000000',
            document: $document,
            createdBy: $this->access->administratorId(),
            changedSections: ChangedSections::json($changedSections),
        ));
    }

    /**
     * The brief the target was last written from in a language, as the
     * editor typed it: the screen puts it back in the form, so a page is
     * written again from its own brief rather than from a blank.
     */
    public function latestBrief(GenerationTarget $target, string $locale): ?Brief
    {
        $brief = $this->latestBriefJson($target, $locale);

        if (null === $brief) {
            return null;
        }

        // Without the file it came with: the ledger holds none of its text,
        // and a page written again from its brief is written without the
        // file unless the editor joins it again.
        return new Brief($brief['text'], \is_string($brief['tone'] ?? null) ? $brief['tone'] : null, \is_string($brief['audience'] ?? null) ? $brief['audience'] : null);
    }

    /**
     * The file the latest brief of the target came with, as the ledger keeps
     * it: its name and its length in characters. Null without one.
     *
     * @return array{name: string, length: int}|null
     */
    public function latestBriefReference(GenerationTarget $target, string $locale): ?array
    {
        $reference = $this->latestBriefJson($target, $locale)['reference'] ?? null;

        if (!\is_array($reference) || !\is_string($reference['name'] ?? null) || '' === $reference['name'] || !\is_int($reference['length'] ?? null)) {
            return null;
        }

        return ['name' => $reference['name'], 'length' => $reference['length']];
    }

    /**
     * The calls made for a target in a language, the latest first.
     *
     * @return list<LedgerEntry>
     */
    public function history(GenerationTarget $target, string $locale, int $limit = 50): array
    {
        $this->interruptStale($target->type, $target->id, $locale);

        return $this->ledger->history($target->type, $target->id, $locale, $limit);
    }

    /**
     * The thread of the target in a language (ADR 23): its turns since the
     * latest brief that wrote a draft, oldest first. A brief that wrote
     * nothing is a turn of the thread it was asked in; without a brief that
     * wrote, every turn read is in the thread. At most $rows rows are read.
     */
    public function thread(GenerationTarget $target, string $locale, int $rows = self::THREAD_ROWS): GenerationThread
    {
        $read = $this->history($target, $locale, $rows);
        $turns = [];
        $opened = false;

        foreach ($read as $row) {
            if (!\in_array($row->values->kind, self::THREAD_KINDS, true)) {
                continue;
            }

            $turns[] = self::turnOf($row);

            if (GenerationRequest::KIND_BRIEF === $row->values->kind && self::STATUS_DONE === $row->values->status) {
                $opened = true;

                break;
            }
        }

        return new GenerationThread(array_reverse($turns), !$opened && \count($read) >= $rows);
    }

    /**
     * One row of the ledger, if it belongs to the target: a screen shows the
     * outcome of the call it just made from its id, and an id of another
     * page's call says nothing here.
     */
    public function find(int $id, GenerationTarget $target, string $locale): ?LedgerEntry
    {
        $this->interruptStale($target->type, $target->id, $locale);

        $row = $this->ledger->find($id);

        return null !== $row && $target->type === $row->values->targetType && $target->id === $row->values->targetId && $locale === $row->values->locale
            ? $row
            : null;
    }

    /**
     * Writes `interrupted` on the calls of a target type that are still
     * `running` and were not touched for STALE_AFTER seconds: the ledger is
     * where a call that died is found out, nothing else watches it.
     * `updated_at` is left as the last touch, which is when the call was
     * last seen alive.
     *
     * @param int|null    $targetId null for every target of the type
     * @param string|null $locale   null for every language
     */
    public function interruptStale(string $targetType, ?int $targetId = null, ?string $locale = null): void
    {
        $this->ledger->interruptSilentSince(
            Clock::get()->now()->modify(\sprintf('-%d seconds', self::STALE_AFTER)),
            $targetType,
            $targetId,
            $locale,
        );
    }

    private static function turnOf(LedgerEntry $row): ThreadTurn
    {
        $asked = self::KIND_MANUAL === $row->values->kind || null === $row->values->brief ? null : json_decode($row->values->brief, true);
        $request = \is_array($asked) && \is_string($asked['text'] ?? null) ? $asked['text'] : null;
        $section = \is_array($asked) && \is_string($asked['section'] ?? null) && '' !== $asked['section'] ? $asked['section'] : null;

        return new ThreadTurn($row, $request, $section, self::changedSectionsOf($row), self::leftOutOf($row));
    }

    /**
     * @return array<string, mixed>|null the JSON of the latest brief of the target, with a text
     */
    private function latestBriefJson(GenerationTarget $target, string $locale): ?array
    {
        $row = $this->ledger->latestOfKind($target->type, $target->id, $locale, GenerationRequest::KIND_BRIEF);

        $brief = null === $row?->values->brief ? null : json_decode($row->values->brief, true);

        if (!\is_array($brief) || !\is_string($brief['text'] ?? null) || '' === trim($brief['text'])) {
            return null;
        }

        return $brief;
    }
}

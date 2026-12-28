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

use OpenStudio\CmsBundle\Content\ProvenanceMark;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Provenance;
use OpenStudio\CmsBundle\Generation\Ai\GatewayFailures;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerProgress;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Generation\Thread\ChangedSections;
use OpenStudio\CmsBundle\Generation\Thread\GenerationThread;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\AdministratorNames;

/**
 * The ledger: one row per call, whatever its outcome. The history an editor
 * iterates from, and the spend the site reads.
 *
 * The cost of a call is the sum of what the usage log of the core says its
 * requests cost; the row keeps the sum and the id of the last request in that
 * log. The site has no price list of its own.
 */
final readonly class GenerationLog
{
    public const string STATUS_DONE = GenerationHistory::STATUS_DONE;
    public const string STATUS_REFUSED = GenerationHistory::STATUS_REFUSED;
    public const string STATUS_INVALID = GenerationHistory::STATUS_INVALID;
    public const string STATUS_FAILED = GenerationHistory::STATUS_FAILED;
    public const string STATUS_RUNNING = GenerationHistory::STATUS_RUNNING;
    public const string STATUS_INTERRUPTED = GenerationHistory::STATUS_INTERRUPTED;
    public const int STALE_AFTER = GenerationHistory::STALE_AFTER;
    public const string KIND_MANUAL = GenerationHistory::KIND_MANUAL;

    public function __construct(
        private AdministratorAccess $access,
        private GenerationLedger $ledger,
        private GatewayFailures $failures,
        private AdministratorNames $names,
        private GenerationHistory $history,
    ) {
    }

    /**
     * @param float             $costUsd         what the requests of the call cost, as the core logged them
     * @param int|null          $logId           the row of the usage log of the core written for the last request of the call, null when none was
     * @param list<WebPageRead> $webPages        the pages the call read, counted
     * @param list<string>      $leftOut         what the answer says the page leaves out of the brief
     * @param int|null          $rowId           the row begin() wrote for the call, completed here; a new row when null
     * @param string|null       $reply           what the model told the editor (ADR 23)
     * @param list<string>      $changedSections the ids of the sections the call changed in the draft it was given
     */
    public function record(
        GenerationRequest $request,
        string $status,
        string $prompt,
        string $model,
        Usage $usage,
        int $turns,
        int $durationMs,
        float $costUsd,
        ?int $logId,
        ?string $requestId = null,
        ?string $stopReason = null,
        ?string $stopCategory = null,
        ?string $error = null,
        ?string $document = null,
        array $webPages = [],
        array $leftOut = [],
        ?Provenance $provenance = null,
        ?int $rowId = null,
        RunDetails $details = new RunDetails(),
        ?string $reply = null,
        array $changedSections = [],
    ): int {
        return $this->write($rowId, new LedgerValues(
            targetType: $request->target->type,
            targetId: $request->target->id,
            locale: $request->locale,
            kind: $request->kind,
            status: $status,
            prompt: $prompt,
            brief: self::briefJson($request),
            model: $model,
            requestId: $requestId,
            logId: $logId,
            stopReason: $stopReason,
            stopCategory: $stopCategory,
            inputTokens: $usage->inputTokens,
            outputTokens: $usage->outputTokens,
            cacheReadTokens: $usage->cacheReadTokens,
            cacheWriteTokens: $usage->cacheWriteTokens,
            turns: $turns,
            costUsd: self::cost($costUsd),
            durationMs: $durationMs,
            error: null !== $error ? mb_substr($error, 0, 60000) : null,
            document: $document,
            provenance: ProvenanceMark::encode($provenance?->toArray()),
            webPages: [] === $webPages ? null : json_encode(array_map(static fn (WebPageRead $page): array => $page->toArray(), $webPages), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            leftOut: [] === $leftOut ? null : json_encode($leftOut, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            effort: $details->effort,
            corrections: $details->corrections,
            retries: $details->retries,
            tools: self::toolsJson($details),
            createdBy: $this->access->administratorId(),
            reply: $reply,
            changedSections: ChangedSections::json($changedSections),
        ));
    }

    /**
     * A call that made or changed a component of the site. A new component
     * has no row until the editor keeps it: its calls are recorded under the
     * id 0, and count in the spend all the same.
     */
    public function recordComponent(
        int $componentId,
        string $locale,
        string $kind,
        string $request,
        string $status,
        string $model,
        Usage $usage,
        int $turns,
        int $durationMs,
        float $costUsd,
        ?int $logId,
        ?string $requestId = null,
        ?string $stopReason = null,
        ?string $stopCategory = null,
        ?string $error = null,
        ?string $component = null,
        ?Provenance $provenance = null,
        ?int $rowId = null,
        RunDetails $details = new RunDetails(),
        ?ReferenceFile $reference = null,
    ): int {
        return $this->write($rowId, new LedgerValues(
            targetType: GenerationTarget::TYPE_COMPONENT,
            targetId: $componentId,
            locale: $locale,
            kind: $kind,
            status: $status,
            prompt: $request,
            brief: self::componentRequestJson($request, $reference),
            model: $model,
            requestId: $requestId,
            logId: $logId,
            stopReason: $stopReason,
            stopCategory: $stopCategory,
            inputTokens: $usage->inputTokens,
            outputTokens: $usage->outputTokens,
            cacheReadTokens: $usage->cacheReadTokens,
            cacheWriteTokens: $usage->cacheWriteTokens,
            turns: $turns,
            costUsd: self::cost($costUsd),
            durationMs: $durationMs,
            error: null !== $error ? mb_substr($error, 0, 60000) : null,
            document: $component,
            provenance: ProvenanceMark::encode($provenance?->toArray()),
            effort: $details->effort,
            corrections: $details->corrections,
            retries: $details->retries,
            tools: self::toolsJson($details),
            createdBy: $this->access->administratorId(),
        ));
    }

    /**
     * Writes the row of a call before its first request to the model, with
     * the status `running`: a call that dies leaves a row, not a gap.
     */
    public function begin(GenerationRequest $request, string $prompt): int
    {
        return $this->ledger->add(new LedgerValues(
            targetType: $request->target->type,
            targetId: $request->target->id,
            locale: $request->locale,
            kind: $request->kind,
            status: self::STATUS_RUNNING,
            prompt: $prompt,
            brief: self::briefJson($request),
            costUsd: self::cost(0.0),
            createdBy: $this->access->administratorId(),
        ));
    }

    /**
     * Writes the row of a generation of a page and holds the page with it:
     * the ledger lets one row alone hold a target in a language, and refuses
     * the second of two claims made together, which is read as "already
     * running", the way a call seen running is. Every write that ends the
     * call gives the hold back.
     *
     * @throws GenerationUnavailableException when a generation already runs for the page in this language
     */
    public function claim(GenerationRequest $request, string $prompt): int
    {
        // The fast path, and the only one that sees a running row written
        // without a hold (by a text, or by a version before the claim).
        $running = $this->runningFor($request->target, $request->locale);

        if (null !== $running) {
            throw $this->refusal($running);
        }

        $id = $this->ledger->claim(new LedgerValues(
            targetType: $request->target->type,
            targetId: $request->target->id,
            locale: $request->locale,
            kind: $request->kind,
            status: self::STATUS_RUNNING,
            prompt: $prompt,
            brief: self::briefJson($request),
            costUsd: self::cost(0.0),
            createdBy: $this->access->administratorId(),
        ));

        if (null === $id) {
            // The call that holds the page may have ended since: no detail then.
            throw $this->refusal($this->runningFor($request->target, $request->locale));
        }

        return $id;
    }

    private function refusal(?LedgerEntry $running): GenerationUnavailableException
    {
        return null === $running
            ? $this->failures->alreadyRunning(null, null)
            : $this->failures->alreadyRunning($running->createdAt ?? new \DateTimeImmutable(), $this->starterOf($running));
    }

    /**
     * The same for a call that writes a component.
     */
    public function beginComponent(int $componentId, string $locale, string $kind, string $request, ?ReferenceFile $reference = null): int
    {
        return $this->ledger->add(new LedgerValues(
            targetType: GenerationTarget::TYPE_COMPONENT,
            targetId: $componentId,
            locale: $locale,
            kind: $kind,
            status: self::STATUS_RUNNING,
            prompt: $request,
            brief: self::componentRequestJson($request, $reference),
            costUsd: self::cost(0.0),
            createdBy: $this->access->administratorId(),
        ));
    }

    /**
     * A running call is alive: its row says how far it got, and `updated_at`
     * moves. One statement, no model loaded.
     */
    public function touch(int $rowId, string $model, Usage $usage, int $turns, int $durationMs, float $costUsd, ?int $logId): void
    {
        $this->ledger->touch($rowId, new LedgerProgress(
            $model,
            $usage->inputTokens,
            $usage->outputTokens,
            $usage->cacheReadTokens,
            $usage->cacheWriteTokens,
            $turns,
            $durationMs,
            self::cost($costUsd),
            $logId,
        ));
    }

    /**
     * The call running now for a target in a language, if one is: the guard
     * refuses a second call on the same page. A running row nobody touched
     * for STALE_AFTER seconds is first written `interrupted`, so it is no
     * call running.
     */
    public function runningFor(GenerationTarget $target, string $locale): ?LedgerEntry
    {
        $this->interruptStale($target->type, $target->id, $locale);

        return $this->ledger->latestRunning($target->type, $target->id, $locale);
    }

    /**
     * The name of the editor who started a call, null when the row has none
     * (a command) or the account is gone.
     */
    public function starterOf(LedgerEntry $row): ?string
    {
        return $this->names->displayName($row->values->createdBy);
    }

    /**
     * @return array<string, int>
     */
    public static function toolsOf(LedgerEntry $row): array
    {
        return GenerationHistory::toolsOf($row);
    }

    /**
     * @return list<string>
     */
    public static function leftOutOf(LedgerEntry $row): array
    {
        return GenerationHistory::leftOutOf($row);
    }

    /**
     * @return list<WebPageRead>
     */
    public static function webPagesOf(LedgerEntry $row): array
    {
        return GenerationHistory::webPagesOf($row);
    }

    /**
     * @param list<string> $changedSections
     */
    public function recordManual(GenerationTarget $target, string $locale, string $document, string $note, array $changedSections = []): int
    {
        return $this->history->recordManual($target, $locale, $document, $note, $changedSections);
    }

    public function thread(GenerationTarget $target, string $locale): GenerationThread
    {
        return $this->history->thread($target, $locale);
    }

    public function latestBrief(GenerationTarget $target, string $locale): ?Brief
    {
        return $this->history->latestBrief($target, $locale);
    }

    /**
     * @return array{name: string, length: int}|null
     */
    public function latestBriefReference(GenerationTarget $target, string $locale): ?array
    {
        return $this->history->latestBriefReference($target, $locale);
    }

    /**
     * @return list<LedgerEntry>
     */
    public function history(GenerationTarget $target, string $locale, int $limit = 50): array
    {
        return $this->history->history($target, $locale, $limit);
    }

    public function find(int $id, GenerationTarget $target, string $locale): ?LedgerEntry
    {
        return $this->history->find($id, $target, $locale);
    }

    public function interruptStale(string $targetType, ?int $targetId = null, ?string $locale = null): void
    {
        $this->history->interruptStale($targetType, $targetId, $locale);
    }

    /**
     * Completes the row begin() wrote, or adds one when there is none.
     */
    private function write(?int $rowId, LedgerValues $values): int
    {
        if (null !== $rowId && null !== $this->ledger->find($rowId)) {
            $this->ledger->overwrite($rowId, $values);

            return $rowId;
        }

        return $this->ledger->add($values);
    }

    private static function cost(float $costUsd): string
    {
        return number_format($costUsd, 6, '.', '');
    }

    private static function toolsJson(RunDetails $details): ?string
    {
        return [] === $details->tools ? null : json_encode($details->tools, \JSON_THROW_ON_ERROR);
    }

    /**
     * The brief as the ledger keeps it. Of a file joined to it: its name, its
     * length and a fingerprint, never its text, which the core keeps with the
     * prompt when the merchant keeps prompts, for as long as it keeps them.
     * A request on one section names it, so the turn names its section
     * whatever came of it (ADR 23).
     */
    private static function briefJson(GenerationRequest $request): string
    {
        $brief = $request->brief;
        $json = ['text' => $brief->text, 'tone' => $brief->tone, 'audience' => $brief->audience];

        if (null !== $request->sectionId) {
            $json['section'] = $request->sectionId;
        }

        if (null !== $brief->reference) {
            $json['reference'] = self::referenceJson($brief->reference);
        }

        return json_encode($json, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
    }

    /**
     * The request of a component as the ledger keeps it: as a brief, the
     * name, length and fingerprint of its file, never its text.
     */
    private static function componentRequestJson(string $request, ?ReferenceFile $reference): string
    {
        $json = ['text' => $request];

        if (null !== $reference) {
            $json['reference'] = self::referenceJson($reference);
        }

        return json_encode($json, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{name: string, length: int, fingerprint: string}
     */
    private static function referenceJson(ReferenceFile $reference): array
    {
        return ['name' => $reference->name, 'length' => $reference->length(), 'fingerprint' => $reference->fingerprint()];
    }

    /**
     * What the site spent since a date, in US dollars.
     */
    public function spentSince(\DateTimeInterface $since): float
    {
        return $this->ledger->spentSince($since);
    }
}

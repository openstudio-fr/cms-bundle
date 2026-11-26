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

namespace TheliaCMS\Generation;

use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationUnavailableException;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerProgress;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Generation\ReferenceFile;
use OpenStudio\CmsBundle\Generation\RunDetails;
use OpenStudio\CmsBundle\Generation\WebPageRead;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use Symfony\Component\Clock\Clock;
use Thelia\Domain\Ai\AiProvenance;
use Thelia\Model\AdminQuery;
use TheliaCMS\Content\ProvenanceMark;
use TheliaCMS\Generation\Ai\GatewayFailures;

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

    public function __construct(
        private AdministratorAccess $access,
        private GenerationLedger $ledger,
        private GatewayFailures $failures,
    ) {
    }

    /**
     * @param float             $costUsd  what the requests of the call cost, as the core logged them
     * @param int|null          $logId    the row of the usage log of the core written for the last request of the call, null when none was
     * @param list<WebPageRead> $webPages the pages the call read, counted
     * @param list<string>      $leftOut  what the answer says the page leaves out of the brief
     * @param int|null          $rowId    the row begin() wrote for the call, completed here; a new row when null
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
        ?AiProvenance $provenance = null,
        ?int $rowId = null,
        RunDetails $details = new RunDetails(),
    ): int {
        return $this->write($rowId, new LedgerValues(
            targetType: $request->target->type,
            targetId: $request->target->id,
            locale: $request->locale,
            kind: $request->kind,
            status: $status,
            prompt: $prompt,
            brief: self::briefJson($request->brief),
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
            provenance: ProvenanceMark::encode($provenance),
            webPages: [] === $webPages ? null : json_encode(array_map(static fn (WebPageRead $page): array => $page->toArray(), $webPages), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            leftOut: [] === $leftOut ? null : json_encode($leftOut, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            effort: $details->effort,
            corrections: $details->corrections,
            retries: $details->retries,
            tools: self::toolsJson($details),
            createdBy: $this->access->administratorId(),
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
        ?AiProvenance $provenance = null,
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
            provenance: ProvenanceMark::encode($provenance),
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
            brief: self::briefJson($request->brief),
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
            brief: self::briefJson($request->brief),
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
        $admin = null === $row->values->createdBy ? null : AdminQuery::create()->findPk($row->values->createdBy);

        if (null === $admin) {
            return null;
        }

        $name = trim($admin->getFirstname().' '.$admin->getLastname());

        return '' !== $name ? $name : $admin->getLogin();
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
     */
    public function recordManual(GenerationTarget $target, string $locale, string $document, string $note): int
    {
        return $this->ledger->add(new LedgerValues(
            targetType: $target->type,
            targetId: $target->id,
            locale: $locale,
            kind: self::KIND_MANUAL,
            status: self::STATUS_DONE,
            prompt: $note,
            costUsd: self::cost(0.0),
            document: $document,
            createdBy: $this->access->administratorId(),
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
     */
    private static function briefJson(Brief $brief): string
    {
        $json = ['text' => $brief->text, 'tone' => $brief->tone, 'audience' => $brief->audience];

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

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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerProgress;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The ledger in memory, for the unit tests of the code that reads or writes
 * it: it holds to GenerationLedgerContract as the adapters do.
 */
final class InMemoryGenerationLedger implements GenerationLedger
{
    private int $last = 0;

    /** @var array<int, array{values: LedgerValues, held: bool, dates: array{string, string}}> */
    private array $rows = [];

    public function add(LedgerValues $values): int
    {
        return $this->store($values, false);
    }

    public function claim(LedgerValues $values): ?int
    {
        foreach ($this->rows as $row) {
            if ($row['held'] && $row['values']->targetType === $values->targetType && $row['values']->targetId === $values->targetId && $row['values']->locale === $values->locale) {
                return null;
            }
        }

        return $this->store($values, true);
    }

    public function overwrite(int $id, LedgerValues $values): void
    {
        if (!isset($this->rows[$id])) {
            return;
        }

        $this->rows[$id] = ['values' => $values, 'held' => false, 'dates' => [$this->rows[$id]['dates'][0], StoredTime::now()]];
    }

    public function touch(int $id, LedgerProgress $progress): void
    {
        $row = $this->rows[$id] ?? null;

        if (null === $row || 'running' !== $row['values']->status) {
            return;
        }

        $values = $row['values'];
        $this->rows[$id]['values'] = new LedgerValues(
            $values->targetType,
            $values->targetId,
            $values->locale,
            $values->kind,
            $values->status,
            $values->prompt,
            $values->brief,
            $progress->model,
            $values->requestId,
            $progress->logId,
            $values->stopReason,
            $values->stopCategory,
            $progress->inputTokens,
            $progress->outputTokens,
            $progress->cacheReadTokens,
            $progress->cacheWriteTokens,
            $progress->turns,
            $progress->costUsd,
            $progress->durationMs,
            $values->error,
            $values->document,
            $values->provenance,
            $values->webPages,
            $values->leftOut,
            $values->effort,
            $values->corrections,
            $values->retries,
            $values->tools,
            $values->createdBy,
            $values->reply,
            $values->changedSections,
        );
        $this->rows[$id]['dates'][1] = StoredTime::now();
    }

    public function find(int $id): ?LedgerEntry
    {
        return isset($this->rows[$id]) ? $this->entry($id) : null;
    }

    public function latestRunning(string $targetType, int $targetId, string $locale): ?LedgerEntry
    {
        $ids = array_keys(array_filter($this->rows, static fn (array $row): bool => 'running' === $row['values']->status && self::isOf($row['values'], $targetType, $targetId, $locale)));

        return [] === $ids ? null : $this->entry(max($ids));
    }

    public function interruptSilentSince(\DateTimeInterface $since, string $targetType, ?int $targetId = null, ?string $locale = null): void
    {
        $limit = StoredTime::of($since);

        foreach ($this->rows as $id => $row) {
            $values = $row['values'];

            if ($values->targetType !== $targetType || 'running' !== $values->status || $row['dates'][1] >= $limit) {
                continue;
            }

            if ((null !== $targetId && $values->targetId !== $targetId) || (null !== $locale && $values->locale !== $locale)) {
                continue;
            }

            // The dates stay as the last touch left them.
            $this->rows[$id]['values'] = $this->withStatus($values, 'interrupted');
            $this->rows[$id]['held'] = false;
        }
    }

    public function latestOfKind(string $targetType, int $targetId, string $locale, string $kind): ?LedgerEntry
    {
        $ids = array_keys(array_filter($this->rows, static fn (array $row): bool => $row['values']->kind === $kind && self::isOf($row['values'], $targetType, $targetId, $locale)));

        return [] === $ids ? null : $this->entry($this->newestFirst($ids)[0]);
    }

    public function history(string $targetType, int $targetId, ?string $locale, int $limit): array
    {
        $ids = array_keys(array_filter($this->rows, static fn (array $row): bool => self::isOf($row['values'], $targetType, $targetId, $locale)));

        return array_map($this->entry(...), \array_slice($this->newestFirst($ids), 0, $limit));
    }

    public function withKindsAndStatus(array $kinds, string $status): array
    {
        $ids = array_keys(array_filter($this->rows, static fn (array $row): bool => \in_array($row['values']->kind, $kinds, true) && $row['values']->status === $status));
        sort($ids);

        return array_map($this->entry(...), $ids);
    }

    public function retarget(array $ids, string $targetType, int $fromTargetId, int $toTargetId): void
    {
        foreach ($ids as $id) {
            $values = $this->rows[$id]['values'] ?? null;

            if (null === $values || $values->targetType !== $targetType || $values->targetId !== $fromTargetId) {
                continue;
            }

            $this->rows[$id]['values'] = new LedgerValues(
                $values->targetType,
                $toTargetId,
                $values->locale,
                $values->kind,
                $values->status,
                $values->prompt,
                $values->brief,
                $values->model,
                $values->requestId,
                $values->logId,
                $values->stopReason,
                $values->stopCategory,
                $values->inputTokens,
                $values->outputTokens,
                $values->cacheReadTokens,
                $values->cacheWriteTokens,
                $values->turns,
                $values->costUsd,
                $values->durationMs,
                $values->error,
                $values->document,
                $values->provenance,
                $values->webPages,
                $values->leftOut,
                $values->effort,
                $values->corrections,
                $values->retries,
                $values->tools,
                $values->createdBy,
                $values->reply,
                $values->changedSections,
            );
        }
    }

    public function spentSince(\DateTimeInterface $since): float
    {
        $limit = StoredTime::of($since);
        $sum = 0.0;

        foreach ($this->rows as $row) {
            if ($row['dates'][0] >= $limit) {
                $sum += (float) $row['values']->costUsd;
            }
        }

        return $sum;
    }

    public function keptPrompts(\DateTimeInterface $before): array
    {
        $limit = StoredTime::of($before);
        $rows = [];

        foreach ($this->rows as $id => $row) {
            if (null !== $row['values']->prompt && (null !== $row['values']->logId || $row['dates'][0] < $limit)) {
                $rows[$id] = $row['values']->logId;
            }
        }

        return $rows;
    }

    public function emptyPrompts(array $ids): int
    {
        $emptied = 0;

        foreach ($ids as $id) {
            $values = $this->rows[$id]['values'] ?? null;

            if (null === $values || null === $values->prompt) {
                continue;
            }

            $this->rows[$id]['values'] = new LedgerValues(
                $values->targetType,
                $values->targetId,
                $values->locale,
                $values->kind,
                $values->status,
                null,
                $values->brief,
                $values->model,
                $values->requestId,
                $values->logId,
                $values->stopReason,
                $values->stopCategory,
                $values->inputTokens,
                $values->outputTokens,
                $values->cacheReadTokens,
                $values->cacheWriteTokens,
                $values->turns,
                $values->costUsd,
                $values->durationMs,
                $values->error,
                $values->document,
                $values->provenance,
                $values->webPages,
                $values->leftOut,
                $values->effort,
                $values->corrections,
                $values->retries,
                $values->tools,
                $values->createdBy,
                $values->reply,
                $values->changedSections,
            );
            ++$emptied;
        }

        return $emptied;
    }

    private function store(LedgerValues $values, bool $held): int
    {
        $now = StoredTime::now();
        $this->rows[++$this->last] = ['values' => $values, 'held' => $held, 'dates' => [$now, $now]];

        return $this->last;
    }

    private static function isOf(LedgerValues $values, string $targetType, int $targetId, ?string $locale): bool
    {
        return $values->targetType === $targetType && $values->targetId === $targetId && (null === $locale || $values->locale === $locale);
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int> by creation date then id, the newest first
     */
    private function newestFirst(array $ids): array
    {
        usort($ids, fn (int $a, int $b): int => $this->rows[$b]['dates'][0] <=> $this->rows[$a]['dates'][0] ?: $b <=> $a);

        return $ids;
    }

    private function withStatus(LedgerValues $values, string $status): LedgerValues
    {
        return new LedgerValues(
            $values->targetType,
            $values->targetId,
            $values->locale,
            $values->kind,
            $status,
            $values->prompt,
            $values->brief,
            $values->model,
            $values->requestId,
            $values->logId,
            $values->stopReason,
            $values->stopCategory,
            $values->inputTokens,
            $values->outputTokens,
            $values->cacheReadTokens,
            $values->cacheWriteTokens,
            $values->turns,
            $values->costUsd,
            $values->durationMs,
            $values->error,
            $values->document,
            $values->provenance,
            $values->webPages,
            $values->leftOut,
            $values->effort,
            $values->corrections,
            $values->retries,
            $values->tools,
            $values->createdBy,
            $values->reply,
            $values->changedSections,
        );
    }

    private function entry(int $id): LedgerEntry
    {
        return new LedgerEntry($id, $this->rows[$id]['values'], StoredTime::read($this->rows[$id]['dates'][0]), StoredTime::read($this->rows[$id]['dates'][1]));
    }
}

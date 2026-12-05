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

/**
 * A ledger that refuses every claim, as the database does when another
 * process wrote the held row between the read and the claim; the running row
 * is read as there or already gone.
 */
final class RefusingGenerationLedger implements GenerationLedger
{
    private int $reads = 0;

    public function __construct(
        private readonly InMemoryGenerationLedger $inner,
        private readonly bool $seenAfterRefusal,
    ) {
    }

    public function claim(LedgerValues $values): ?int
    {
        return null;
    }

    public function latestRunning(string $targetType, int $targetId, string $locale): ?LedgerEntry
    {
        // The first read, before the claim, sees nothing; the next one, after the refusal, sees the holder or nothing.
        if (1 === ++$this->reads || !$this->seenAfterRefusal) {
            return null;
        }

        return new LedgerEntry(1, new LedgerValues($targetType, $targetId, $locale, 'brief', 'running'), new \DateTimeImmutable(), new \DateTimeImmutable());
    }

    public function add(LedgerValues $values): int
    {
        return $this->inner->add($values);
    }

    public function overwrite(int $id, LedgerValues $values): void
    {
        $this->inner->overwrite($id, $values);
    }

    public function touch(int $id, LedgerProgress $progress): void
    {
        $this->inner->touch($id, $progress);
    }

    public function find(int $id): ?LedgerEntry
    {
        return $this->inner->find($id);
    }

    public function interruptSilentSince(\DateTimeInterface $since, string $targetType, ?int $targetId = null, ?string $locale = null): void
    {
        $this->inner->interruptSilentSince($since, $targetType, $targetId, $locale);
    }

    public function latestOfKind(string $targetType, int $targetId, string $locale, string $kind): ?LedgerEntry
    {
        return $this->inner->latestOfKind($targetType, $targetId, $locale, $kind);
    }

    public function history(string $targetType, int $targetId, ?string $locale, int $limit): array
    {
        return $this->inner->history($targetType, $targetId, $locale, $limit);
    }

    public function withKindsAndStatus(array $kinds, string $status): array
    {
        return $this->inner->withKindsAndStatus($kinds, $status);
    }

    public function retarget(array $ids, string $targetType, int $fromTargetId, int $toTargetId): void
    {
        $this->inner->retarget($ids, $targetType, $fromTargetId, $toTargetId);
    }

    public function spentSince(\DateTimeInterface $since): float
    {
        return $this->inner->spentSince($since);
    }

    public function keptPrompts(\DateTimeInterface $before): array
    {
        return $this->inner->keptPrompts($before);
    }

    public function emptyPrompts(array $ids): int
    {
        return $this->inner->emptyPrompts($ids);
    }
}

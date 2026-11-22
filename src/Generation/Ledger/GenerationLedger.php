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

namespace OpenStudio\CmsBundle\Generation\Ledger;

/**
 * The storage of the ledger of the calls to the model: the rows of
 * `cms_page_generation`, one per call, whatever its outcome, and one per change
 * made by hand. A target is a type and an id (a page, a content of the
 * catalogue, a component of the site); the newest first means by creation date,
 * then by id.
 *
 * A write stamps the dates of the row from the clock of the core
 * (Storage\StoredTime), but the interruption of a silent call, which keeps
 * them. One running call per target and language is not guaranteed here: the
 * code that starts a call reads latestRunning() first, as it does today.
 */
interface GenerationLedger
{
    /** Stores a new row and gives its id. */
    public function add(LedgerValues $values): int;

    /**
     * Writes all the values of a row again, its creation date kept. An
     * unknown id is left as it is.
     */
    public function overwrite(int $id, LedgerValues $values): void;

    /** What a running call has done so far; a row that is not running is left as it is. */
    public function touch(int $id, LedgerProgress $progress): void;

    public function find(int $id): ?LedgerEntry;

    /** The newest running row of the target in the language. */
    public function latestRunning(string $targetType, int $targetId, string $locale): ?LedgerEntry;

    /**
     * Running rows of the type (of one target, of one language) whose last
     * write is older than the moment given are written interrupted.
     */
    public function interruptSilentSince(\DateTimeInterface $since, string $targetType, ?int $targetId = null, ?string $locale = null): void;

    /** The newest row of this kind for the target in the language. */
    public function latestOfKind(string $targetType, int $targetId, string $locale, string $kind): ?LedgerEntry;

    /**
     * The newest rows of the target, in one language or in all.
     *
     * @return list<LedgerEntry>
     */
    public function history(string $targetType, int $targetId, ?string $locale, int $limit): array;

    /**
     * Every row of these kinds with this status, oldest first.
     *
     * @param list<string> $kinds
     *
     * @return list<LedgerEntry>
     */
    public function withKindsAndStatus(array $kinds, string $status): array;

    /**
     * Moves rows of a type from one target to another: the calls made for a
     * component before it had an id (0) go to it once it is kept. A row of
     * another type or of another target is left as it is.
     *
     * @param list<int> $ids
     */
    public function retarget(array $ids, string $targetType, int $fromTargetId, int $toTargetId): void;

    /** What the rows created since the moment given cost, in dollars. */
    public function spentSince(\DateTimeInterface $since): float;
}

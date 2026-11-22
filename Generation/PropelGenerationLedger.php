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

use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerColumns;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerProgress;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Storage\StoredTime;
use Propel\Runtime\ActiveQuery\Criteria;
use Propel\Runtime\Map\TableMap;
use TheliaCMS\Model\CmsPageGeneration;
use TheliaCMS\Model\CmsPageGenerationQuery;

/**
 * The ledger in `cms_page_generation`, through the Propel models of the module.
 */
final readonly class PropelGenerationLedger implements GenerationLedger
{
    private const string RUNNING = 'running';

    private const string INTERRUPTED = 'interrupted';

    public function add(LedgerValues $values): int
    {
        $now = StoredTime::now();
        $row = new CmsPageGeneration();
        $row->fromArray(LedgerColumns::of($values), TableMap::TYPE_FIELDNAME);
        $row->setCreatedAt($now)->setUpdatedAt($now)->save();

        return (int) $row->getId();
    }

    public function overwrite(int $id, LedgerValues $values): void
    {
        $row = CmsPageGenerationQuery::create()->findPk($id);

        if (null === $row) {
            return;
        }

        $row->fromArray(LedgerColumns::of($values), TableMap::TYPE_FIELDNAME);
        $row->setUpdatedAt(StoredTime::now())->save();
    }

    public function touch(int $id, LedgerProgress $progress): void
    {
        CmsPageGenerationQuery::create()
            ->filterById($id)
            ->filterByStatus(self::RUNNING)
            ->update([
                'Model' => $progress->model,
                'InputTokens' => $progress->inputTokens,
                'OutputTokens' => $progress->outputTokens,
                'CacheReadTokens' => $progress->cacheReadTokens,
                'CacheWriteTokens' => $progress->cacheWriteTokens,
                'Turns' => $progress->turns,
                'DurationMs' => $progress->durationMs,
                'CostUsd' => $progress->costUsd,
                'LogId' => $progress->logId,
                'UpdatedAt' => StoredTime::now(),
            ]);
    }

    public function find(int $id): ?LedgerEntry
    {
        $row = CmsPageGenerationQuery::create()->findPk($id);

        return null === $row ? null : $this->entry($row);
    }

    public function latestRunning(string $targetType, int $targetId, string $locale): ?LedgerEntry
    {
        $row = $this->ofTarget($targetType, $targetId, $locale)
            ->filterByStatus(self::RUNNING)
            ->orderById(Criteria::DESC)
            ->findOne();

        return null === $row ? null : $this->entry($row);
    }

    public function interruptSilentSince(\DateTimeInterface $since, string $targetType, ?int $targetId = null, ?string $locale = null): void
    {
        $query = CmsPageGenerationQuery::create()
            ->filterByTargetType($targetType)
            ->filterByStatus(self::RUNNING)
            ->filterByUpdatedAt(StoredTime::of($since), Criteria::LESS_THAN);

        if (null !== $targetId) {
            $query->filterByTargetId($targetId);
        }

        if (null !== $locale) {
            $query->filterByLocale($locale);
        }

        // A query update: the timestampable behaviour does not run, the dates stay.
        $query->update(['Status' => self::INTERRUPTED]);
    }

    public function latestOfKind(string $targetType, int $targetId, string $locale, string $kind): ?LedgerEntry
    {
        $row = $this->ofTarget($targetType, $targetId, $locale)
            ->filterByKind($kind)
            ->orderByCreatedAt(Criteria::DESC)
            ->orderById(Criteria::DESC)
            ->findOne();

        return null === $row ? null : $this->entry($row);
    }

    public function history(string $targetType, int $targetId, ?string $locale, int $limit): array
    {
        $rows = $this->ofTarget($targetType, $targetId, $locale)
            ->orderByCreatedAt(Criteria::DESC)
            ->orderById(Criteria::DESC)
            ->limit($limit)
            ->find();

        return array_map($this->entry(...), iterator_to_array($rows, false));
    }

    public function withKindsAndStatus(array $kinds, string $status): array
    {
        if ([] === $kinds) {
            return [];
        }

        $rows = CmsPageGenerationQuery::create()
            ->filterByKind($kinds, Criteria::IN)
            ->filterByStatus($status)
            ->orderById()
            ->find();

        return array_map($this->entry(...), iterator_to_array($rows, false));
    }

    public function retarget(array $ids, string $targetType, int $fromTargetId, int $toTargetId): void
    {
        if ([] === $ids) {
            return;
        }

        CmsPageGenerationQuery::create()
            ->filterByTargetType($targetType)
            ->filterByTargetId($fromTargetId)
            ->filterById($ids, Criteria::IN)
            ->update(['TargetId' => $toTargetId]);
    }

    public function spentSince(\DateTimeInterface $since): float
    {
        $sum = CmsPageGenerationQuery::create()
            ->filterByCreatedAt(StoredTime::of($since), Criteria::GREATER_EQUAL)
            ->withColumn('SUM(cms_page_generation.cost_usd)', 'spent')
            ->select(['spent'])
            ->findOne();

        return (float) ($sum ?? 0);
    }

    private function ofTarget(string $targetType, int $targetId, ?string $locale): CmsPageGenerationQuery
    {
        $query = CmsPageGenerationQuery::create()
            ->filterByTargetType($targetType)
            ->filterByTargetId($targetId);

        return null === $locale ? $query : $query->filterByLocale($locale);
    }

    private function entry(CmsPageGeneration $row): LedgerEntry
    {
        $createdAt = $row->getCreatedAt(StoredTime::FORMAT);
        $updatedAt = $row->getUpdatedAt(StoredTime::FORMAT);

        return new LedgerEntry(
            (int) $row->getId(),
            LedgerColumns::values($row->toArray(TableMap::TYPE_FIELDNAME)),
            \is_string($createdAt) ? StoredTime::read($createdAt) : null,
            \is_string($updatedAt) ? StoredTime::read($updatedAt) : null,
        );
    }
}

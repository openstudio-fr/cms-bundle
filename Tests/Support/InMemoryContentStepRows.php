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

use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\Storage\ContentStepRows;
use OpenStudio\CmsBundle\Content\Editing\Storage\StepValues;
use OpenStudio\CmsBundle\Content\Editing\Storage\StoredStep;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The steps of Undo in memory, for the unit tests of the code that reads or writes them: it holds to
 * ContentStepRowsContract as the adapters do.
 */
final class InMemoryContentStepRows implements ContentStepRows
{
    private int $last = 0;

    /** @var array<int, array{key: ContentKey, values: StepValues, undone: bool, dates: array{string, string}}> */
    private array $rows = [];

    /**
     * @return array{string, string}
     */
    public function dates(int $id): array
    {
        return $this->rows[$id]['dates'];
    }

    public function count(ContentKey $key): int
    {
        return \count($this->idsOf($key));
    }

    public function add(ContentKey $key, StepValues $values): int
    {
        $now = StoredTime::now();
        $this->rows[++$this->last] = ['key' => $key, 'values' => $values, 'undone' => false, 'dates' => [$now, $now]];

        return $this->last;
    }

    public function latestDone(ContentKey $key): ?StoredStep
    {
        $ids = array_filter($this->idsOf($key), fn (int $id): bool => !$this->rows[$id]['undone']);

        return [] === $ids ? null : $this->stored(max($ids));
    }

    public function firstUndone(ContentKey $key): ?StoredStep
    {
        $ids = array_filter($this->idsOf($key), fn (int $id): bool => $this->rows[$id]['undone']);

        return [] === $ids ? null : $this->stored(min($ids));
    }

    public function markUndone(ContentKey $key, int $id, string $documentBefore): void
    {
        if (!isset($this->rows[$id]) || !$this->sameKey($this->rows[$id]['key'], $key)) {
            return;
        }

        $v = $this->rows[$id]['values'];
        $this->rows[$id]['values'] = new StepValues($v->action, $v->section, $documentBefore, $v->provenanceBefore, $v->documentAfter, $v->provenanceAfter, $v->createdBy);
        $this->rows[$id]['undone'] = true;
        $this->rows[$id]['dates'][1] = StoredTime::now();
    }

    public function markRedone(ContentKey $key, int $id, string $documentAfter): void
    {
        if (!isset($this->rows[$id]) || !$this->sameKey($this->rows[$id]['key'], $key)) {
            return;
        }

        $v = $this->rows[$id]['values'];
        $this->rows[$id]['values'] = new StepValues($v->action, $v->section, $v->documentBefore, $v->provenanceBefore, $documentAfter, $v->provenanceAfter, $v->createdBy);
        $this->rows[$id]['undone'] = false;
        $this->rows[$id]['dates'][1] = StoredTime::now();
    }

    public function removeUndone(ContentKey $key): int
    {
        $ids = array_filter($this->idsOf($key), fn (int $id): bool => $this->rows[$id]['undone']);

        foreach ($ids as $id) {
            unset($this->rows[$id]);
        }

        return \count($ids);
    }

    public function keepLatest(ContentKey $key, int $kept): int
    {
        $ids = $this->idsOf($key);
        rsort($ids);

        if (\count($ids) <= $kept) {
            return 0;
        }

        $gone = \array_slice($ids, $kept);

        foreach ($gone as $id) {
            unset($this->rows[$id]);
        }

        return \count($gone);
    }

    public function removeOfContent(string $kind, int $contentId): int
    {
        $gone = 0;

        foreach ($this->rows as $id => $row) {
            if ($row['key']->kind === $kind && $row['key']->id === $contentId) {
                unset($this->rows[$id]);
                ++$gone;
            }
        }

        return $gone;
    }

    /**
     * @return list<int>
     */
    private function idsOf(ContentKey $key): array
    {
        return array_keys(array_filter($this->rows, fn (array $row): bool => $this->sameKey($row['key'], $key)));
    }

    private function sameKey(ContentKey $a, ContentKey $b): bool
    {
        return $a->kind === $b->kind && $a->id === $b->id && $a->locale === $b->locale;
    }

    private function stored(int $id): StoredStep
    {
        $v = $this->rows[$id]['values'];

        return new StoredStep(
            $id,
            $v->action,
            $v->section,
            $v->documentBefore,
            $v->provenanceBefore,
            $v->documentAfter,
            $v->provenanceAfter,
            $this->rows[$id]['undone'],
            $v->createdBy,
            StoredTime::read($this->rows[$id]['dates'][0]),
            StoredTime::read($this->rows[$id]['dates'][1]),
        );
    }
}

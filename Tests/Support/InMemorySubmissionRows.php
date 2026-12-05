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

use OpenStudio\CmsBundle\Form\Storage\StoredSubmission;
use OpenStudio\CmsBundle\Form\Storage\SubmissionCriteria;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Form\Storage\SubmissionValues;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The answers to the forms in memory, for the unit tests of the code that reads or writes them: it
 * holds to SubmissionRowsContract as the adapters do. The forms it knows are the ones registered with
 * it, as the key of `form_id` makes the table know the forms.
 */
final class InMemorySubmissionRows implements SubmissionRows
{
    private int $last = 0;

    /** @var array<int, true> */
    private array $forms = [];

    /** @var array<int, array{form: int, values: SubmissionValues, status: string, dates: array{string, string}}> */
    private array $rows = [];

    public function registerForm(int $formId): int
    {
        $this->forms[$formId] = true;

        return $formId;
    }

    /** Takes the answers of the form with it, as `ON DELETE CASCADE` does. */
    public function eraseForm(int $formId): void
    {
        unset($this->forms[$formId]);

        foreach ($this->rows as $id => $row) {
            if ($row['form'] === $formId) {
                unset($this->rows[$id]);
            }
        }
    }

    /**
     * @return array{string, string}
     */
    public function dates(int $id): array
    {
        return $this->rows[$id]['dates'];
    }

    public function rowCount(int $formId): int
    {
        return \count(array_filter($this->rows, static fn (array $row): bool => $row['form'] === $formId));
    }

    public function add(int $formId, SubmissionValues $values): int
    {
        if (!isset($this->forms[$formId])) {
            throw new \RuntimeException('No such form: the key of the answers refuses it.');
        }

        $now = StoredTime::now();
        $this->rows[++$this->last] = ['form' => $formId, 'values' => $values, 'status' => 'new', 'dates' => [$now, $now]];

        return $this->last;
    }

    public function find(int $formId, int $id): ?StoredSubmission
    {
        return isset($this->rows[$id]) && $this->rows[$id]['form'] === $formId ? $this->stored($id) : null;
    }

    public function selected(int $formId, array $ids): array
    {
        $found = [];

        foreach (array_unique($ids) as $id) {
            if (isset($this->rows[$id]) && $this->rows[$id]['form'] === $formId) {
                $found[$id] = $this->stored($id);
            }
        }

        ksort($found);

        return array_values($found);
    }

    public function page(int $formId, SubmissionCriteria $criteria, int $page, int $perPage): array
    {
        return array_map($this->stored(...), \array_slice($this->newestFirst($formId, $criteria), max(0, $page - 1) * $perPage, $perPage));
    }

    public function count(int $formId, SubmissionCriteria $criteria = new SubmissionCriteria()): int
    {
        return \count($this->kept($formId, $criteria));
    }

    public function each(int $formId, SubmissionCriteria $criteria): \Generator
    {
        foreach ($this->newestFirst($formId, $criteria) as $id) {
            yield $this->stored($id);
        }
    }

    public function countsByDay(int $formId, SubmissionCriteria $criteria): array
    {
        $counts = [];

        foreach ($this->kept($formId, $criteria) as $id) {
            $day = substr($this->rows[$id]['dates'][0], 0, 10);
            $counts[$day] = ($counts[$day] ?? 0) + 1;
        }

        ksort($counts);

        return $counts;
    }

    public function dataOf(int $formId, SubmissionCriteria $criteria): \Generator
    {
        foreach ($this->kept($formId, $criteria) as $id) {
            yield $id => $this->rows[$id]['values']->data;
        }
    }

    public function changeStatus(int $formId, array $ids, string $status): int
    {
        $changed = 0;

        foreach (array_unique($ids) as $id) {
            if (isset($this->rows[$id]) && $this->rows[$id]['form'] === $formId && $this->rows[$id]['status'] !== $status) {
                $this->rows[$id]['status'] = $status;
                $this->rows[$id]['dates'][1] = StoredTime::now();
                ++$changed;
            }
        }

        return $changed;
    }

    public function remove(int $formId, array $ids): int
    {
        $removed = 0;

        foreach (array_unique($ids) as $id) {
            if (isset($this->rows[$id]) && $this->rows[$id]['form'] === $formId) {
                unset($this->rows[$id]);
                ++$removed;
            }
        }

        return $removed;
    }

    public function countCreatedBefore(int $formId, \DateTimeImmutable $cutoff): int
    {
        return \count($this->createdBefore($formId, $cutoff));
    }

    public function removeCreatedBefore(int $formId, \DateTimeImmutable $cutoff): int
    {
        $due = $this->createdBefore($formId, $cutoff);

        foreach ($due as $id) {
            unset($this->rows[$id]);
        }

        return \count($due);
    }

    public function countAll(): int
    {
        return \count($this->rows);
    }

    public function countSince(\DateTimeImmutable $since): int
    {
        $since = StoredTime::of($since);

        return \count(array_filter($this->rows, static fn (array $row): bool => $row['dates'][0] >= $since));
    }

    /**
     * @return list<int>
     */
    private function createdBefore(int $formId, \DateTimeImmutable $cutoff): array
    {
        $cutoff = StoredTime::of($cutoff);

        return array_keys(array_filter($this->rows, static fn (array $row): bool => $row['form'] === $formId && $row['dates'][0] < $cutoff));
    }

    /**
     * @return list<int> by id
     */
    private function kept(int $formId, SubmissionCriteria $criteria): array
    {
        $ids = [];

        foreach ($this->rows as $id => $row) {
            $created = $row['dates'][0];

            if ($row['form'] !== $formId
                || (null !== $criteria->statuses && !\in_array($row['status'], $criteria->statuses, true))
                || ('' !== $criteria->email && (null === $row['values']->email || false === stripos($row['values']->email, $criteria->email)))
                || (null !== $criteria->from && $created < $criteria->from->format('Y-m-d 00:00:00'))
                || (null !== $criteria->to && $created >= $criteria->to->modify('+1 day')->format('Y-m-d 00:00:00'))
                || (null !== $criteria->ids && !\in_array($id, $criteria->ids, true))
            ) {
                continue;
            }

            $ids[] = $id;
        }

        sort($ids);

        return $ids;
    }

    /**
     * @return list<int>
     */
    private function newestFirst(int $formId, SubmissionCriteria $criteria): array
    {
        $ids = $this->kept($formId, $criteria);
        usort($ids, fn (int $a, int $b): int => [$this->rows[$b]['dates'][0], $b] <=> [$this->rows[$a]['dates'][0], $a]);

        return $ids;
    }

    private function stored(int $id): StoredSubmission
    {
        $row = $this->rows[$id];

        return new StoredSubmission(
            $id,
            $row['form'],
            $row['values']->locale,
            $row['values']->email,
            $row['values']->data,
            $row['values']->ipHash,
            $row['status'],
            StoredTime::read($row['dates'][0]),
            StoredTime::read($row['dates'][1]),
        );
    }
}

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

use OpenStudio\CmsBundle\Content\Site\Storage\ComponentCodeTakenException;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentRows;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentValues;
use OpenStudio\CmsBundle\Content\Site\Storage\StoredComponent;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The components in memory, for the unit tests of the code that reads or
 * writes them: it holds to ComponentRowsContract as the adapters do. The
 * marks of the calls it keeps are those it was given, and `dropGeneration()`
 * does what the database does when a row of the ledger goes.
 */
final class InMemoryComponentRows implements ComponentRows
{
    private int $last = 0;

    private int $lastGeneration = 0;

    /** @var array<int, true> */
    private array $generations = [];

    /** @var array<int, array{values: ComponentValues, createdBy: ?int, updatedBy: ?int, dates: array{string, string}}> */
    private array $rows = [];

    public function all(): array
    {
        return $this->sorted(array_keys($this->rows));
    }

    public function withStatus(string $status): array
    {
        return $this->sorted(array_keys(array_filter($this->rows, static fn (array $row): bool => $row['values']->status === $status)));
    }

    public function find(string $code): ?StoredComponent
    {
        $id = $this->idOf($code);

        return null === $id ? null : $this->stored($id);
    }

    public function findById(int $id): ?StoredComponent
    {
        return isset($this->rows[$id]) ? $this->stored($id) : null;
    }

    public function add(ComponentValues $values, ?int $author): int
    {
        if (null !== $this->idOf($values->code)) {
            throw new ComponentCodeTakenException(\sprintf('A component already holds the code "%s".', $values->code));
        }

        $this->holdsTheCall($values->generationId);

        $now = StoredTime::now();
        $this->rows[++$this->last] = ['values' => $values, 'createdBy' => $author, 'updatedBy' => $author, 'dates' => [$now, $now]];

        return $this->last;
    }

    public function rewrite(string $code, ComponentValues $values, ?int $author): void
    {
        $id = $this->idOf($code);

        if (null !== $id) {
            $this->holdsTheCall($values->generationId);
            $this->rows[$id]['values'] = new ComponentValues($code, $values->label, $values->description, $values->props, $values->sample, $values->template, $values->css, $values->provenance, $values->status, $values->generationId);
            $this->rows[$id]['updatedBy'] = $author;
            $this->rows[$id]['dates'][1] = StoredTime::now();
        }
    }

    public function setStatus(string $code, string $status, ?int $author): void
    {
        $id = $this->idOf($code);

        if (null !== $id) {
            $values = $this->rows[$id]['values'];
            $this->rows[$id]['values'] = new ComponentValues($values->code, $values->label, $values->description, $values->props, $values->sample, $values->template, $values->css, $values->provenance, $status, $values->generationId);
            $this->rows[$id]['updatedBy'] = $author;
            $this->rows[$id]['dates'][1] = StoredTime::now();
        }
    }

    public function remove(string $code): void
    {
        $id = $this->idOf($code);

        if (null !== $id) {
            unset($this->rows[$id]);
        }
    }

    /** A row of the ledger, as far as a key to it goes: only its number. */
    public function aGeneration(): int
    {
        $this->generations[++$this->lastGeneration] = true;

        return $this->lastGeneration;
    }

    public function dropGeneration(int $generationId): void
    {
        unset($this->generations[$generationId]);

        foreach ($this->rows as $id => $row) {
            if ($row['values']->generationId === $generationId) {
                $values = $row['values'];
                $this->rows[$id]['values'] = new ComponentValues($values->code, $values->label, $values->description, $values->props, $values->sample, $values->template, $values->css, $values->provenance, $values->status, null);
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

    /** What the key to the ledger does: a mark the ledger does not hold is refused. */
    private function holdsTheCall(?int $generationId): void
    {
        if (null !== $generationId && !isset($this->generations[$generationId])) {
            throw new \RuntimeException(\sprintf('The ledger holds no call %d.', $generationId));
        }
    }

    private function idOf(string $code): ?int
    {
        foreach ($this->rows as $id => $row) {
            if ($row['values']->code === $code) {
                return $id;
            }
        }

        return null;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<StoredComponent>
     */
    private function sorted(array $ids): array
    {
        usort($ids, fn (int $a, int $b): int => strcasecmp($this->rows[$a]['values']->code, $this->rows[$b]['values']->code));

        return array_map($this->stored(...), $ids);
    }

    private function stored(int $id): StoredComponent
    {
        $row = $this->rows[$id];
        $values = $row['values'];

        return new StoredComponent(
            $id,
            $values->code,
            $values->label,
            $values->description,
            $values->props,
            $values->sample,
            $values->template,
            $values->css,
            $values->provenance,
            $values->status,
            $values->generationId,
            $row['createdBy'],
            $row['updatedBy'],
            StoredTime::read($row['dates'][0]),
            StoredTime::read($row['dates'][1]),
        );
    }
}

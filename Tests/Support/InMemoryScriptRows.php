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

use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Script\Storage\ScriptValues;
use OpenStudio\CmsBundle\Script\Storage\StoredScript;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The snippets in memory, for the unit tests of the code that reads or writes
 * them: it holds to ScriptRowsContract as the adapters do.
 */
final class InMemoryScriptRows implements ScriptRows
{
    private int $last = 0;

    /** @var array<int, array{values: ScriptValues, createdBy: ?int, updatedBy: ?int, dates: array{string, string}}> */
    private array $rows = [];

    public function all(): array
    {
        return array_map($this->stored(...), array_keys($this->rows));
    }

    public function activeIn(string $placement): array
    {
        return array_map($this->stored(...), array_keys(array_filter(
            $this->rows,
            static fn (array $row): bool => $row['values']->active && $row['values']->placement === $placement,
        )));
    }

    public function find(int $id): ?StoredScript
    {
        return isset($this->rows[$id]) ? $this->stored($id) : null;
    }

    public function add(ScriptValues $values, ?int $author): int
    {
        $now = StoredTime::now();
        $this->rows[++$this->last] = ['values' => $values, 'createdBy' => $author, 'updatedBy' => $author, 'dates' => [$now, $now]];

        return $this->last;
    }

    public function change(int $id, ScriptValues $values, ?int $author): void
    {
        if (isset($this->rows[$id])) {
            $this->rows[$id]['values'] = $values;
            $this->rows[$id]['updatedBy'] = $author;
            $this->rows[$id]['dates'][1] = StoredTime::now();
        }
    }

    public function remove(int $id): void
    {
        unset($this->rows[$id]);
    }

    /**
     * @return array{string, string}
     */
    public function dates(int $id): array
    {
        return $this->rows[$id]['dates'];
    }

    private function stored(int $id): StoredScript
    {
        $row = $this->rows[$id];
        $values = $row['values'];

        return new StoredScript(
            $id,
            $values->title,
            $values->placement,
            $values->consentCategory,
            $values->active,
            $values->content,
            $values->note,
            $row['createdBy'],
            $row['updatedBy'],
            StoredTime::read($row['dates'][0]),
            StoredTime::read($row['dates'][1]),
        );
    }
}

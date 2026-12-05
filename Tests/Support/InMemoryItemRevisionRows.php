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

use OpenStudio\CmsBundle\Catalogue\Storage\ItemRevisionRows;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\Revision;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The versions of the catalogue items in memory, for the unit tests of the code that reads or writes them: it holds
 * to ItemRevisionRowsContract as the Thelia adapter does.
 */
final class InMemoryItemRevisionRows implements ItemRevisionRows
{
    private int $last = 0;

    /** @var array<int, array{key: ContentKey, snapshot: ContentSnapshot, label: ?string, author: ?int, dates: array{string, string}}> */
    private array $rows = [];

    /**
     * @return array{string, string}
     */
    public function dates(int $id): array
    {
        return $this->rows[$id]['dates'];
    }

    public function author(int $id): ?int
    {
        return $this->rows[$id]['author'];
    }

    public function add(ContentKey $key, ContentSnapshot $snapshot, ?string $label, ?int $createdBy): void
    {
        $now = StoredTime::now();
        $this->rows[++$this->last] = ['key' => $key, 'snapshot' => $snapshot, 'label' => $label, 'author' => $createdBy, 'dates' => [$now, $now]];
    }

    public function revisions(ContentKey $key, ?string $label, int $offset = 0, ?int $limit = null): array
    {
        $ids = array_keys(array_filter($this->rows, fn (array $row): bool => $this->same($row['key'], $key) && $row['label'] === $label));
        usort($ids, fn (int $a, int $b): int => [$this->rows[$b]['dates'][0], $b] <=> [$this->rows[$a]['dates'][0], $a]);

        return array_map($this->revision(...), \array_slice($ids, max(0, $offset), $limit));
    }

    public function find(ContentKey $key, ?string $label, int $revisionId): ?Revision
    {
        $row = $this->rows[$revisionId] ?? null;

        return null === $row || !$this->same($row['key'], $key) || $row['label'] !== $label ? null : $this->revision($revisionId);
    }

    public function remove(ContentKey $key, int $revisionId): void
    {
        $row = $this->rows[$revisionId] ?? null;

        if (null !== $row && $this->same($row['key'], $key)) {
            unset($this->rows[$revisionId]);
        }
    }

    public function removeOfItem(string $itemType, int $itemId): void
    {
        $this->rows = array_filter($this->rows, static fn (array $row): bool => $row['key']->kind !== $itemType || $row['key']->id !== $itemId);
    }

    private function same(ContentKey $a, ContentKey $b): bool
    {
        return $a->kind === $b->kind && $a->id === $b->id && $a->locale === $b->locale;
    }

    private function revision(int $id): Revision
    {
        return new Revision($id, StoredTime::read($this->rows[$id]['dates'][0]), $this->rows[$id]['snapshot']);
    }
}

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

use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\Revision;
use OpenStudio\CmsBundle\Page\Storage\PageRevisionRows;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The versions of the pages in memory, for the unit tests of the code that reads or writes them: it holds to
 * PageRevisionRowsContract as the adapters do. Any page id is a page, as in a Symfony application that has no
 * table of the pages yet.
 */
final class InMemoryPageRevisionRows implements PageRevisionRows
{
    private int $last = 0;

    /** @var array<int, array{page: int, locale: string, snapshot: ContentSnapshot, label: ?string, author: ?int, dates: array{string, string}}> */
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

    public function add(int $pageId, string $locale, ContentSnapshot $snapshot, ?string $label, ?int $createdBy): void
    {
        $now = StoredTime::now();
        $this->rows[++$this->last] = ['page' => $pageId, 'locale' => $locale, 'snapshot' => $snapshot, 'label' => $label, 'author' => $createdBy, 'dates' => [$now, $now]];
    }

    public function revisions(int $pageId, string $locale, ?string $label, int $offset = 0, ?int $limit = null): array
    {
        $ids = array_keys(array_filter($this->rows, static fn (array $row): bool => $row['page'] === $pageId && $row['locale'] === $locale && $row['label'] === $label));
        usort($ids, fn (int $a, int $b): int => [$this->rows[$b]['dates'][0], $b] <=> [$this->rows[$a]['dates'][0], $a]);

        return array_map($this->revision(...), \array_slice($ids, max(0, $offset), $limit));
    }

    public function find(int $pageId, string $locale, ?string $label, int $revisionId): ?Revision
    {
        $row = $this->rows[$revisionId] ?? null;

        return null === $row || $row['page'] !== $pageId || $row['locale'] !== $locale || $row['label'] !== $label ? null : $this->revision($revisionId);
    }

    public function remove(int $pageId, string $locale, int $revisionId): void
    {
        $row = $this->rows[$revisionId] ?? null;

        if (null !== $row && $row['page'] === $pageId && $row['locale'] === $locale) {
            unset($this->rows[$revisionId]);
        }
    }

    private function revision(int $id): Revision
    {
        return new Revision($id, StoredTime::read($this->rows[$id]['dates'][0]), $this->rows[$id]['snapshot']);
    }
}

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

namespace TheliaCMS\Page;

use OpenStudio\CmsBundle\Page\PageTagName;
use OpenStudio\CmsBundle\Page\Storage\PageListRows;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Page\Storage\StoredTag;
use Propel\Runtime\Connection\ConnectionInterface;

/**
 * Reads the tags of the site and the pages that carry them; PageTagWriter
 * changes them. The front office reads tagged pages through
 * PublishedPageRepository::withTag(), which only returns what is online.
 */
final readonly class PageTagRepository
{
    public function __construct(
        private PageTagRows $rows,
        private PageListRows $listing,
    ) {
    }

    /**
     * Every tag, in alphabetical order.
     *
     * @return list<StoredTag>
     */
    public function all(?ConnectionInterface $connection = null): array
    {
        return $this->rows->all();
    }

    /**
     * The names by id, for a select or a listing: one query for every row.
     *
     * @return array<int, string>
     */
    public function namesById(?ConnectionInterface $connection = null): array
    {
        $names = [];

        foreach ($this->all($connection) as $tag) {
            $names[$tag->id] = $tag->name;
        }

        return $names;
    }

    public function find(int $id, ?ConnectionInterface $connection = null): ?StoredTag
    {
        return $this->rows->find($id);
    }

    /**
     * Compared as the column compares it, which ignores case: "Recette" finds
     * "recette".
     */
    public function findByName(string $name, ?ConnectionInterface $connection = null): ?StoredTag
    {
        $name = PageTagName::normalize($name);

        if ('' === $name) {
            return null;
        }

        return $this->rows->findByName($name);
    }

    /**
     * Every page carrying the tag, drafts and binned pages included: what the
     * back office needs to say what a deletion detaches.
     *
     * @return list<int>
     */
    public function pageIdsOf(StoredTag $tag): array
    {
        return $this->listing->idsOfTag($tag->id);
    }

    public function countPagesOf(StoredTag $tag): int
    {
        return $this->pageCountsByTag()[$tag->id] ?? 0;
    }

    /**
     * The same count for every tag at once, the binned pages included.
     *
     * @return array<int, int>
     */
    public function pageCountsByTag(): array
    {
        return $this->listing->countsByTag();
    }
}

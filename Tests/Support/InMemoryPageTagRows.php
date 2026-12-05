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

use OpenStudio\CmsBundle\Page\PageTagExistsException;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Page\Storage\StoredTag;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The tags in memory, for the unit tests of the code that reads or writes them: it holds to PageTagRowsContract as
 * the adapters do.
 */
final class InMemoryPageTagRows implements PageTagRows
{
    private int $last = 0;

    /** @var array<int, array{name: string, color: ?string, textColor: ?string, dates: array{string, string}}> */
    private array $tags = [];

    /**
     * @return array{string, string}
     */
    public function dates(int $id): array
    {
        return $this->tags[$id]['dates'];
    }

    public function all(): array
    {
        $ids = array_keys($this->tags);
        usort($ids, fn (int $a, int $b): int => GeneralCollation::compare($this->tags[$a]['name'], $this->tags[$b]['name']));

        return array_map($this->stored(...), $ids);
    }

    public function find(int $id): ?StoredTag
    {
        return isset($this->tags[$id]) ? $this->stored($id) : null;
    }

    public function findByName(string $name): ?StoredTag
    {
        $id = $this->idOf($name);

        return null === $id ? null : $this->stored($id);
    }

    public function add(string $name, ?string $color, ?string $textColor): StoredTag
    {
        if (null !== $this->idOf($name)) {
            throw new PageTagExistsException($name);
        }

        $now = StoredTime::now();
        $this->tags[++$this->last] = ['name' => $name, 'color' => $color, 'textColor' => $textColor, 'dates' => [$now, $now]];

        return $this->stored($this->last);
    }

    public function rename(int $id, string $name): void
    {
        if (!isset($this->tags[$id])) {
            return;
        }

        $holder = $this->idOf($name);

        if (null !== $holder && $holder !== $id) {
            throw new PageTagExistsException($name);
        }

        $this->tags[$id]['name'] = $name;
        $this->tags[$id]['dates'][1] = StoredTime::now();
    }

    public function recolor(int $id, ?string $color, ?string $textColor): void
    {
        if (!isset($this->tags[$id])) {
            return;
        }

        $this->tags[$id]['color'] = $color;
        $this->tags[$id]['textColor'] = $textColor;
        $this->tags[$id]['dates'][1] = StoredTime::now();
    }

    public function delete(int $id): void
    {
        unset($this->tags[$id]);
    }

    private function idOf(string $name): ?int
    {
        foreach ($this->tags as $id => $tag) {
            if (GeneralCollation::fold($tag['name']) === GeneralCollation::fold($name)) {
                return $id;
            }
        }

        return null;
    }

    private function stored(int $id): StoredTag
    {
        $tag = $this->tags[$id];

        return new StoredTag($id, $tag['name'], $tag['color'], $tag['textColor'], StoredTime::read($tag['dates'][0]), StoredTime::read($tag['dates'][1]));
    }
}

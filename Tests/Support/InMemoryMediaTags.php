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

use OpenStudio\CmsBundle\Media\Library\MediaTag;
use OpenStudio\CmsBundle\Media\Library\MediaTags;

/**
 * The tags of the media library held in memory, with the links to records:
 * for the unit tests of the code that reads them, and shared with the double
 * of the library, which drops the links of a record it deletes.
 */
final class InMemoryMediaTags implements MediaTags
{
    private int $lastTag = 0;

    /** @var array<int, MediaTag> */
    private array $tags = [];

    /** @var array<string, array{int, int}> record and tag, by pair */
    private array $links = [];

    public function create(array $titles, ?string $colour = null): int
    {
        $id = ++$this->lastTag;
        $this->tags[$id] = new MediaTag($id, $titles, $colour);

        return $id;
    }

    public function findMany(array $ids): array
    {
        $found = [];

        foreach ($ids as $id) {
            if (isset($this->tags[$id])) {
                $found[$id] = $this->tags[$id];
            }
        }

        return $found;
    }

    public function titled(string $title): array
    {
        $wanted = mb_strtolower($title);

        return array_keys(array_filter($this->tags, static fn (MediaTag $tag): bool => \in_array($wanted, array_map(mb_strtolower(...), $tag->titles), true)));
    }

    public function titledLike(string $text): array
    {
        return array_keys(array_filter($this->tags, static function (MediaTag $tag) use ($text): bool {
            foreach ($tag->titles as $title) {
                if (false !== mb_stripos($title, $text)) {
                    return true;
                }
            }

            return false;
        }));
    }

    public function link(int $record, int $tag): void
    {
        $this->links[$record.':'.$tag] = [$record, $tag];
    }

    public function unlink(int $record, int $tag): int
    {
        $linked = isset($this->links[$record.':'.$tag]);
        unset($this->links[$record.':'.$tag]);

        return $linked ? 1 : 0;
    }

    public function tagsOf(array $records): array
    {
        $tags = [];

        foreach ($this->links as [$record, $tag]) {
            if (\in_array($record, $records, true)) {
                $tags[$record][] = $tag;
            }
        }

        foreach ($tags as &$ofRecord) {
            sort($ofRecord);
        }

        return $tags;
    }

    public function recordsTagged(int $tag): array
    {
        $records = [];

        foreach ($this->links as [$record, $linked]) {
            if ($linked === $tag) {
                $records[] = $record;
            }
        }

        sort($records);

        return $records;
    }

    /** The links of a record that the library deleted. */
    public function forget(int $record): void
    {
        $this->links = array_filter($this->links, static fn (array $link): bool => $link[0] !== $record);
    }
}

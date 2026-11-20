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

namespace OpenStudio\CmsBundle\Media\Library;

/**
 * The tags of the media library, and which records carry them.
 */
interface MediaTags
{
    /**
     * @param array<string, string> $titles by locale
     *
     * @return int the id of the new tag
     */
    public function create(array $titles, ?string $colour = null): int;

    /**
     * @param list<int> $ids
     *
     * @return array<int, MediaTag> by id; an id with no tag is absent
     */
    public function findMany(array $ids): array;

    /**
     * The tags whose whole title is this one in some language, whatever the
     * case, the oldest first.
     *
     * @return list<int>
     */
    public function titled(string $title): array;

    /**
     * The tags whose title holds this text in some language, whatever the case.
     *
     * @return list<int>
     */
    public function titledLike(string $text): array;

    /**
     * Links a record and a tag. A pair linked already is not checked: linking
     * it again is not an error.
     */
    public function link(int $record, int $tag): void;

    /**
     * @return int how many links went
     */
    public function unlink(int $record, int $tag): int;

    /**
     * @param list<int> $records
     *
     * @return array<int, list<int>> the ids of the tags of each record, by record; a record with no tag is absent
     */
    public function tagsOf(array $records): array;

    /**
     * @return list<int> the records that carry the tag
     */
    public function recordsTagged(int $tag): array;
}

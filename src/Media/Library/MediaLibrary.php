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

use OpenStudio\CmsBundle\Media\MediaOrder;
use Symfony\Component\HttpFoundation\File\File;

/**
 * The media library of the host: images and videos, their files and their
 * texts. The type of a file is read from its content, never from its name, and
 * a drawing is cleaned before it is kept.
 *
 * The CMS applies its own ceilings on weight and dimensions before it calls
 * the library, which has none.
 */
interface MediaLibrary
{
    /**
     * Keeps a file as a new record. The file is moved into the library.
     *
     * @param ?string $title in the locale; the name the file was submitted under when null
     *
     * @throws UnsupportedMediaException when the type of the content is not accepted
     * @throws UnreadableSvgException    when a drawing cannot be kept
     */
    public function store(File $file, ?string $title, string $locale): MediaRecord;

    /**
     * Puts another file behind a record: the id, the texts and the tags stay,
     * the file gets a new name and what is read from it is read again. A title
     * is set in the locale, from the submitted name, only when it has none.
     * A refused file leaves the record and its file as they were.
     *
     * @throws MediaNotFoundException
     * @throws UnsupportedMediaException
     * @throws UnreadableSvgException
     */
    public function replace(int $id, File $file, string $locale): MediaRecord;

    /**
     * Writes the three texts of a record in a language, all of them.
     *
     * @throws MediaNotFoundException
     */
    public function describe(int $id, string $locale, MediaTexts $texts): void;

    /**
     * @throws MediaNotFoundException
     */
    public function markDecorative(int $id, bool $decorative): void;

    /**
     * Removes the file, its stored variants, the record and its tag links,
     * whether a page shows it or not. False when there is no such record.
     */
    public function delete(int $id): bool;

    public function find(int $id): ?MediaRecord;

    /**
     * @param list<int> $ids
     *
     * @return array<int, MediaRecord> by id, in the order asked; an id the library does not hold is absent
     */
    public function findMany(array $ids): array;

    /** The record whose stored file bears this name. */
    public function findByFileName(string $fileName): ?MediaRecord;

    /**
     * The path of the stored file, in the one directory that holds every file
     * of the library. Null for a record with no file.
     */
    public function pathOf(MediaRecord $record): ?string;

    /**
     * @param list<int> $ids
     *
     * @return list<int> those of the ids that match, in the order given; an id the library does not hold is left out
     */
    public function matching(array $ids, MediaCriteria $criteria): array;

    /**
     * One page of these records in an order. A title is read in the locale,
     * then in the fallback locale (blank counting as missing), then the stored
     * file name stands for it; equal titles go by ascending id. By weight, the
     * heaviest first, then the newest.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    public function ordered(array $ids, MediaOrder $order, string $locale, string $fallbackLocale, int $offset, int $limit): array;
}

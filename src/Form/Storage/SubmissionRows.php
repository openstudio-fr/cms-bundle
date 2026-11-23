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

namespace OpenStudio\CmsBundle\Form\Storage;

/**
 * The answers to the forms. Every gesture names the form: an id of another form is never
 * reached. The database removes the answers of a form that goes (`ON DELETE CASCADE`).
 *
 * The lists come newest first (creation date, then id); the data of the answers comes by id.
 */
interface SubmissionRows
{
    /** Answers read, or whose ids are read, at a time by `each()` and `dataOf()`. */
    public const int BATCH = 500;

    /**
     * Stores an answer as `new` and gives its id; both dates come from the clock of the core.
     * A form that does not exist refuses it (the key of `form_id`), with the error of the storage.
     */
    public function add(int $formId, SubmissionValues $values): int;

    /** The answer of the form, null when it is not an answer to that form. */
    public function find(int $formId, int $id): ?StoredSubmission;

    /**
     * The answers of the form among the ids given, by id.
     *
     * @param list<int> $ids
     *
     * @return list<StoredSubmission>
     */
    public function selected(int $formId, array $ids): array;

    /**
     * One page of the answers the criteria keep, newest first. A page is counted from 1.
     *
     * @return list<StoredSubmission>
     */
    public function page(int $formId, SubmissionCriteria $criteria, int $page, int $perPage): array;

    public function count(int $formId, SubmissionCriteria $criteria = new SubmissionCriteria()): int;

    /**
     * Every answer the criteria keep, in the order of the list, for an export: the ids are read first and
     * the rows a batch at a time, so an answer arriving meanwhile neither shifts nor doubles one.
     *
     * @return \Generator<int, StoredSubmission>
     */
    public function each(int $formId, SubmissionCriteria $criteria): \Generator;

    /**
     * How many answers arrived each day, the days without any left out.
     *
     * @return array<string, int> by day, as `Y-m-d`, oldest first
     */
    public function countsByDay(int $formId, SubmissionCriteria $criteria): array;

    /**
     * The data of the answers the criteria keep, as stored, by id, a batch at a time.
     *
     * @return \Generator<int, string|null> by id of the answer
     */
    public function dataOf(int $formId, SubmissionCriteria $criteria): \Generator;

    /**
     * Gives the status to those among the ids that have another, with a new update date. The others
     * are left as they are, dates included.
     *
     * @param list<int> $ids
     *
     * @return int how many changed
     */
    public function changeStatus(int $formId, array $ids, string $status): int;

    /**
     * Deletes the answers among the ids given.
     *
     * @param list<int> $ids
     *
     * @return int how many were deleted
     */
    public function remove(int $formId, array $ids): int;

    /** How many answers of the form arrived before the date, the date itself left out. */
    public function countCreatedBefore(int $formId, \DateTimeImmutable $cutoff): int;

    /**
     * Deletes the answers of the form that arrived before the date, the date itself left out.
     *
     * @return int how many were deleted
     */
    public function removeCreatedBefore(int $formId, \DateTimeImmutable $cutoff): int;

    /** How many answers every form holds, the bin included. */
    public function countAll(): int;

    /** How many answers, every form, arrived at the date or after it. */
    public function countSince(\DateTimeImmutable $since): int;
}

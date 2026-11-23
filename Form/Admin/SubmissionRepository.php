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

namespace TheliaCMS\Form\Admin;

use OpenStudio\CmsBundle\Form\Admin\SubmissionFilters;
use OpenStudio\CmsBundle\Form\FieldType;
use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use OpenStudio\CmsBundle\Form\Storage\StoredSubmission;
use OpenStudio\CmsBundle\Form\Storage\SubmissionCriteria;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Form\SubmissionData;
use OpenStudio\CmsBundle\Form\SubmissionStatus;

/**
 * Reads the submissions of a form, narrowed by the filters of the list, and
 * changes their status.
 */
final readonly class SubmissionRepository
{
    public const int PER_PAGE = 25;

    public function __construct(
        private SubmissionRows $rows,
    ) {
    }

    /**
     * The answers of the form the filters keep. The answers asked for are
     * matched here, once: their values are JSON, which SQL cannot read on every
     * database the module runs on.
     */
    public function search(StoredForm $form, SubmissionFilters $filters): SubmissionSearch
    {
        if ([] === $filters->answers) {
            return new SubmissionSearch($form, $filters);
        }

        $ids = [];

        foreach ($this->rows->dataOf($form->id, $this->criteria(new SubmissionSearch($form, $filters), null)) as $id => $data) {
            if ($filters->matches(SubmissionData::decode($data))) {
                $ids[] = $id;
            }
        }

        return new SubmissionSearch($form, $filters, $ids);
    }

    /**
     * @return list<array{id: int, locale: string, email: ?string, status: SubmissionStatus, created_at: string, answers: list<array<string, mixed>>}>
     */
    public function page(SubmissionSearch $search, int $page = 1): array
    {
        return array_map($this->asArray(...), $this->rows->page($search->form->id, $this->criteria($search, $search->filters->statuses()), $page, self::PER_PAGE));
    }

    public function count(SubmissionSearch $search): int
    {
        return $this->rows->count($search->form->id, $this->criteria($search, $search->filters->statuses()));
    }

    /**
     * How many answers each status holds, for every other filter of the list:
     * the tabs say what each one would show.
     *
     * @return array<string, int> by value of the status, every status present
     */
    public function countsByStatus(SubmissionSearch $search): array
    {
        $counts = [];

        foreach (SubmissionStatus::cases() as $status) {
            $counts[$status->value] = $this->rows->count($search->form->id, $this->criteria($search, [$status]));
        }

        return $counts;
    }

    /**
     * Every submission matching the search, for the export, not one page of
     * them: the point of the export is to hand over everything about a person
     * in one go. The port reads them a batch at a time, in the order of the list.
     *
     * @return \Generator<int, array{id: int, locale: string, email: ?string, status: SubmissionStatus, created_at: string, answers: list<array<string, mixed>>}>
     */
    public function each(SubmissionSearch $search): \Generator
    {
        foreach ($this->rows->each($search->form->id, $this->criteria($search, $search->filters->statuses())) as $submission) {
            yield $this->asArray($submission);
        }
    }

    /**
     * How many answers of the list arrived each day, the days without any left
     * out.
     *
     * @return array<string, int> by day, as `Y-m-d`, oldest first
     */
    public function countsByDay(SubmissionSearch $search): array
    {
        return $this->rows->countsByDay($search->form->id, $this->criteria($search, $search->filters->statuses()));
    }

    /**
     * The decoded answers of every submission of the list, a batch at a time.
     *
     * @return \Generator<int, list<array<string, mixed>>> by id of the submission
     */
    public function answersOf(SubmissionSearch $search): \Generator
    {
        foreach ($this->rows->dataOf($search->form->id, $this->criteria($search, $search->filters->statuses())) as $id => $data) {
            yield $id => SubmissionData::decode($data);
        }
    }

    /**
     * The answers given to the questions with choices, every submission of the
     * form included whatever the list shows: what can be asked for does not
     * change with the period or the tab.
     *
     * @return array<string, array{label: string, type: string, values: list<string>}> by name of the question, in the order first met
     */
    public function choiceAnswers(StoredForm $form): array
    {
        $questions = [];

        foreach ($this->rows->dataOf($form->id, new SubmissionCriteria()) as $data) {
            foreach (SubmissionData::decode($data) as $answer) {
                $type = FieldType::tryFrom($answer['type']);
                $value = $answer['value'];

                if (null === $type || !($type->hasChoices() || $type->isDropDown()) || !\is_string($value) || '' === $value) {
                    continue;
                }

                $questions[$answer['name']] ??= ['label' => $answer['label'], 'type' => $type->value, 'values' => []];
                $questions[$answer['name']]['values'][$value] = $value;
            }
        }

        foreach ($questions as $name => $question) {
            $values = array_values($question['values']);
            sort($values, \SORT_NATURAL | \SORT_FLAG_CASE);
            $questions[$name]['values'] = $values;
        }

        return $questions;
    }

    public function find(StoredForm $form, int $id): ?StoredSubmission
    {
        return $this->rows->find($form->id, $id);
    }

    /**
     * The submissions of the form among the given ones.
     *
     * @param list<int> $ids
     *
     * @return list<StoredSubmission>
     */
    public function selected(StoredForm $form, array $ids): array
    {
        return $this->rows->selected($form->id, $ids);
    }

    /**
     * @param list<StoredSubmission> $submissions
     *
     * @return int how many changed: those already so are left alone
     */
    public function setStatus(StoredForm $form, array $submissions, SubmissionStatus $status): int
    {
        return $this->rows->changeStatus($form->id, $this->idsOf($submissions), $status->value);
    }

    /**
     * @param list<StoredSubmission> $submissions
     *
     * @return int how many were deleted
     */
    public function delete(StoredForm $form, array $submissions): int
    {
        return $this->rows->remove($form->id, $this->idsOf($submissions));
    }

    /**
     * @param list<SubmissionStatus>|null $statuses null for every status
     */
    private function criteria(SubmissionSearch $search, ?array $statuses): SubmissionCriteria
    {
        $filters = $search->filters;

        return new SubmissionCriteria(
            null === $statuses ? null : array_map(static fn (SubmissionStatus $status): string => $status->value, $statuses),
            // Partial, because whoever answers a request to be forgotten is
            // reading an address off an email and may only have part of it.
            $filters->email,
            $filters->from,
            $filters->to,
            $search->ids,
        );
    }

    /**
     * @param list<StoredSubmission> $submissions
     *
     * @return list<int>
     */
    private function idsOf(array $submissions): array
    {
        return array_map(static fn (StoredSubmission $submission): int => $submission->id, $submissions);
    }

    /**
     * @return array{id: int, locale: string, email: ?string, status: SubmissionStatus, created_at: string, answers: list<array<string, mixed>>}
     */
    private function asArray(StoredSubmission $submission): array
    {
        return [
            'id' => $submission->id,
            'locale' => $submission->locale,
            'email' => $submission->email,
            // A value written by hand in the table reads as a new answer.
            'status' => SubmissionStatus::tryFrom($submission->status) ?? SubmissionStatus::New,
            'created_at' => $submission->createdAt?->format('Y-m-d H:i:s') ?? '',
            'answers' => SubmissionData::decode($submission->data),
        ];
    }
}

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

namespace OpenStudio\CmsBundle\Form\Admin;

use OpenStudio\CmsBundle\Form\FieldType;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use OpenStudio\CmsBundle\Form\Storage\StoredFormField;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;

/**
 * Reads what the form screens display. No writes here: those go through
 * CmsFormWriter, which is the only place that knows what has to travel with a
 * change.
 */
final readonly class CmsFormRepository
{
    public function __construct(
        private FormRows $rows,
        private SubmissionRows $submissions,
    ) {
    }

    /**
     * @return list<FormRow>
     */
    public function forms(string $locale): array
    {
        $rows = [];

        foreach ($this->rows->liveForms() as $form) {
            $rows[] = new FormRow(
                form: $form,
                locale: $locale,
                fieldCount: $this->rows->fieldCount($form->id),
                submissionCount: $this->submissionCount($form),
            );
        }

        return $rows;
    }

    /**
     * The forms that were not deleted, by code.
     *
     * @return list<StoredForm>
     */
    public function liveForms(): array
    {
        return $this->rows->liveForms();
    }

    public function find(int $id): ?StoredForm
    {
        return $this->rows->liveForm($id);
    }

    public function submissionCount(StoredForm $form): int
    {
        return $this->submissions->count($form->id);
    }

    public function findField(StoredForm $form, int $fieldId): ?StoredFormField
    {
        return $this->rows->field($form->id, $fieldId);
    }

    /**
     * The fields of a form in the order they are shown, each knowing whether it
     * can still move.
     *
     * @return list<FieldRow>
     */
    public function fieldRows(StoredForm $form, string $locale): array
    {
        $fields = $this->rows->fields($form->id);
        $last = \count($fields) - 1;
        $rows = [];

        foreach ($fields as $index => $field) {
            $label = $field->textIn($locale)->label;

            $rows[] = new FieldRow(
                field: $field,
                label: $label,
                type: FieldType::fromStorage($field->type),
                canMoveUp: $index > 0,
                canMoveDown: $index < $last,
                // A field with no label in a language is left out of the form
                // in that language: an input nobody can name is unusable, and
                // it is invisible to a screen reader.
                isTranslated: '' !== trim((string) $label),
            );
        }

        return $rows;
    }
}

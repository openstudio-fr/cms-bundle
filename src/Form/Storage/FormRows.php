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

interface FormRows
{
    /** The form of this id, binned or not; null when there is none. */
    public function form(int $formId): ?StoredForm;

    /** The form of this id when it is not in the bin. */
    public function liveForm(int $formId): ?StoredForm;

    /** The form under this code, binned or not. */
    public function formByCode(string $code): ?StoredForm;

    /** The form under this code when it is not in the bin. */
    public function liveFormByCode(string $code): ?StoredForm;

    /**
     * The forms not in the bin, by code.
     *
     * @return list<StoredForm>
     */
    public function liveForms(): array;

    /**
     * Those of these ids that are the id of a form not in the bin, in ascending order; an id that is no form, or a form
     * in the bin, is left out, and an empty list asks nothing.
     *
     * @param list<int> $formIds
     *
     * @return list<int>
     */
    public function liveFormIds(array $formIds): array;

    /**
     * Every form, the bin included, by code.
     *
     * @return list<StoredForm>
     */
    public function forms(): array;

    /** Whether a form, binned or not, links its legal notice to this page. */
    public function privacyPolicyCites(int $pageId): bool;

    /**
     * Adds a form and gives its id; its texts are written in the languages named.
     *
     * @param array<string, FormTexts> $texts by locale
     *
     * @throws FormCodeTakenException when a form, binned or not, already holds the code
     */
    public function addForm(FormValues $values, array $texts = []): int;

    /**
     * Writes the values of the form again and the texts in the languages named: the other
     * languages keep theirs. The bin is left as it is. An unknown form is left as it is.
     *
     * @param array<string, FormTexts> $texts by locale
     *
     * @throws FormCodeTakenException when another form already holds the code
     */
    public function changeForm(int $formId, FormValues $values, array $texts): void;

    /** Sends the form to the bin: it keeps its code, its fields and its texts. */
    public function binForm(int $formId): void;

    /** Brings the form back from the bin. */
    public function restoreForm(int $formId): void;

    /**
     * The fields of a form by position, then by id.
     *
     * @return list<StoredFormField>
     */
    public function fields(int $formId): array;

    /** One field, null when it is not a field of that form. */
    public function field(int $formId, int $fieldId): ?StoredFormField;

    public function fieldCount(int $formId): int;

    /** Whether a field of the form holds the name, the one of the id given left out. */
    public function fieldNameTaken(int $formId, string $name, ?int $exceptFieldId = null): bool;

    /** The position after the last field of the form: 1 for a form with none. */
    public function nextFieldPosition(int $formId): int;

    /**
     * Adds a field at the position given and gives its id.
     *
     * @param array<string, FieldTexts> $texts by locale
     *
     * @throws FieldNameTakenException when a field of the form already holds the name
     */
    public function addField(int $formId, int $position, FieldValues $values, array $texts = []): int;

    /**
     * Writes the values of the field again and the texts in the languages named: the other
     * languages keep theirs, the position stays. An unknown field is left as it is.
     *
     * @param array<string, FieldTexts> $texts by locale
     *
     * @throws FieldNameTakenException when another field of the form already holds the name
     */
    public function changeField(int $fieldId, FieldValues $values, array $texts): void;

    /**
     * Gives fields of the form their positions; one whose position does not change is left as
     * it is, dates included. A field of another form is not touched.
     *
     * @param array<int, int> $positions position by field id
     */
    public function arrangeFields(int $formId, array $positions): void;

    /** Deletes the field of the form with its texts. */
    public function removeField(int $formId, int $fieldId): void;

    /** Deletes every field of the form with their texts. */
    public function clearFields(int $formId): void;
}

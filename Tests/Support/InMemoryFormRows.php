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

use OpenStudio\CmsBundle\Form\Storage\FieldNameTakenException;
use OpenStudio\CmsBundle\Form\Storage\FieldTexts;
use OpenStudio\CmsBundle\Form\Storage\FieldValues;
use OpenStudio\CmsBundle\Form\Storage\FormCodeTakenException;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\FormTexts;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use OpenStudio\CmsBundle\Form\Storage\StoredFormField;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The forms and their fields in memory, for the unit tests of the code that reads or writes
 * them: it holds to FormRowsContract as the adapters do.
 */
final class InMemoryFormRows implements FormRows
{
    private int $lastForm = 0;

    private int $lastField = 0;

    /** @var array<int, array{values: FormValues, texts: array<string, FormTexts>, deleted: ?string, dates: array{string, string}}> */
    private array $forms = [];

    /** @var array<int, array{form: int, position: int, values: FieldValues, texts: array<string, FieldTexts>, dates: array{string, string}}> */
    private array $fields = [];

    public function form(int $formId): ?StoredForm
    {
        return isset($this->forms[$formId]) ? $this->stored($formId) : null;
    }

    public function liveForm(int $formId): ?StoredForm
    {
        return isset($this->forms[$formId]) && null === $this->forms[$formId]['deleted'] ? $this->stored($formId) : null;
    }

    public function formByCode(string $code): ?StoredForm
    {
        foreach ($this->forms as $id => $form) {
            if ($form['values']->code === $code) {
                return $this->stored($id);
            }
        }

        return null;
    }

    public function liveFormByCode(string $code): ?StoredForm
    {
        foreach ($this->forms as $id => $form) {
            if ($form['values']->code === $code && null === $form['deleted']) {
                return $this->stored($id);
            }
        }

        return null;
    }

    public function liveForms(): array
    {
        return $this->byCode(static fn (array $form): bool => null === $form['deleted']);
    }

    public function liveFormIds(array $formIds): array
    {
        $found = array_values(array_unique(array_filter($formIds, fn (int $id): bool => isset($this->forms[$id]) && null === $this->forms[$id]['deleted'])));
        sort($found);

        return $found;
    }

    public function forms(): array
    {
        return $this->byCode(static fn (array $form): bool => true);
    }

    public function privacyPolicyCites(int $pageId): bool
    {
        foreach ($this->forms as $form) {
            if ($form['values']->privacyPolicyPageId === $pageId) {
                return true;
            }
        }

        return false;
    }

    public function addForm(FormValues $values, array $texts = []): int
    {
        $this->assertFree($values->code);
        $now = StoredTime::now();
        $id = ++$this->lastForm;
        ksort($texts);
        $this->forms[$id] = ['values' => $values, 'texts' => $texts, 'deleted' => null, 'dates' => [$now, $now]];

        return $id;
    }

    public function changeForm(int $formId, FormValues $values, array $texts): void
    {
        if (!isset($this->forms[$formId])) {
            return;
        }

        $this->assertFree($values->code, $formId);
        $form = &$this->forms[$formId];
        $form['values'] = $values;
        $form['texts'] = $texts + $form['texts'];
        ksort($form['texts']);
        $form['dates'][1] = StoredTime::now();
    }

    public function binForm(int $formId): void
    {
        if (isset($this->forms[$formId])) {
            $now = StoredTime::now();
            $this->forms[$formId]['deleted'] = $now;
            $this->forms[$formId]['dates'][1] = $now;
        }
    }

    public function restoreForm(int $formId): void
    {
        if (isset($this->forms[$formId])) {
            $this->forms[$formId]['deleted'] = null;
            $this->forms[$formId]['dates'][1] = StoredTime::now();
        }
    }

    public function fields(int $formId): array
    {
        $ids = array_keys(array_filter($this->fields, static fn (array $field): bool => $field['form'] === $formId));
        usort($ids, fn (int $a, int $b): int => [$this->fields[$a]['position'], $a] <=> [$this->fields[$b]['position'], $b]);

        return array_map($this->storedField(...), $ids);
    }

    public function field(int $formId, int $fieldId): ?StoredFormField
    {
        return isset($this->fields[$fieldId]) && $this->fields[$fieldId]['form'] === $formId ? $this->storedField($fieldId) : null;
    }

    public function fieldCount(int $formId): int
    {
        return \count(array_filter($this->fields, static fn (array $field): bool => $field['form'] === $formId));
    }

    public function fieldNameTaken(int $formId, string $name, ?int $exceptFieldId = null): bool
    {
        foreach ($this->fields as $id => $field) {
            if ($field['form'] === $formId && $field['values']->name === $name && $id !== $exceptFieldId) {
                return true;
            }
        }

        return false;
    }

    public function nextFieldPosition(int $formId): int
    {
        $positions = array_map(
            static fn (array $field): int => $field['position'],
            array_filter($this->fields, static fn (array $field): bool => $field['form'] === $formId),
        );

        return [] === $positions ? 1 : max($positions) + 1;
    }

    public function addField(int $formId, int $position, FieldValues $values, array $texts = []): int
    {
        if (!isset($this->forms[$formId])) {
            throw new \LogicException(\sprintf('No form #%d.', $formId));
        }

        if ($this->fieldNameTaken($formId, $values->name)) {
            throw new FieldNameTakenException(\sprintf('A field of the form already holds the name "%s".', $values->name));
        }

        $now = StoredTime::now();
        $id = ++$this->lastField;
        ksort($texts);
        $this->fields[$id] = ['form' => $formId, 'position' => $position, 'values' => $values, 'texts' => $texts, 'dates' => [$now, $now]];

        return $id;
    }

    public function changeField(int $fieldId, FieldValues $values, array $texts): void
    {
        if (!isset($this->fields[$fieldId])) {
            return;
        }

        if ($this->fieldNameTaken($this->fields[$fieldId]['form'], $values->name, $fieldId)) {
            throw new FieldNameTakenException(\sprintf('A field of the form already holds the name "%s".', $values->name));
        }

        $field = &$this->fields[$fieldId];
        $field['values'] = $values;
        $field['texts'] = $texts + $field['texts'];
        ksort($field['texts']);
        $field['dates'][1] = StoredTime::now();
    }

    public function arrangeFields(int $formId, array $positions): void
    {
        $now = StoredTime::now();

        foreach ($positions as $fieldId => $position) {
            if (isset($this->fields[$fieldId]) && $this->fields[$fieldId]['form'] === $formId && $this->fields[$fieldId]['position'] !== $position) {
                $this->fields[$fieldId]['position'] = $position;
                $this->fields[$fieldId]['dates'][1] = $now;
            }
        }
    }

    public function removeField(int $formId, int $fieldId): void
    {
        if (isset($this->fields[$fieldId]) && $this->fields[$fieldId]['form'] === $formId) {
            unset($this->fields[$fieldId]);
        }
    }

    public function clearFields(int $formId): void
    {
        foreach ($this->fields as $id => $field) {
            if ($field['form'] === $formId) {
                unset($this->fields[$id]);
            }
        }
    }

    /** What the database does when the row of a form is deleted: its fields and its texts go. */
    public function erase(int $formId): void
    {
        unset($this->forms[$formId]);
        $this->clearFields($formId);
    }

    /**
     * @return array{string, string}
     */
    public function formDates(int $formId): array
    {
        return $this->forms[$formId]['dates'];
    }

    /**
     * @return array{string, string}
     */
    public function fieldDates(int $fieldId): array
    {
        return $this->fields[$fieldId]['dates'];
    }

    /**
     * @return array{int, int}
     */
    public function totals(): array
    {
        return [\count($this->forms), \count($this->fields)];
    }

    public function formTextRows(int $formId): int
    {
        return \count($this->forms[$formId]['texts'] ?? []);
    }

    public function fieldTextRows(int $fieldId): int
    {
        return \count($this->fields[$fieldId]['texts'] ?? []);
    }

    public function fieldRows(int $formId): int
    {
        return $this->fieldCount($formId);
    }

    /**
     * @param callable(array{values: FormValues, texts: array<string, FormTexts>, deleted: ?string, dates: array{string, string}}): bool $keep
     *
     * @return list<StoredForm>
     */
    private function byCode(callable $keep): array
    {
        $ids = array_keys(array_filter($this->forms, $keep));
        usort($ids, fn (int $a, int $b): int => strcmp($this->forms[$a]['values']->code, $this->forms[$b]['values']->code));

        return array_map($this->stored(...), $ids);
    }

    private function assertFree(string $code, ?int $exceptFormId = null): void
    {
        foreach ($this->forms as $id => $form) {
            if ($form['values']->code === $code && $id !== $exceptFormId) {
                throw new FormCodeTakenException(\sprintf('A form already holds the code "%s".', $code));
            }
        }
    }

    private function stored(int $id): StoredForm
    {
        $form = $this->forms[$id];
        $values = $form['values'];

        return new StoredForm(
            $id,
            $values->code,
            $values->active,
            $values->recipients,
            $values->storeSubmissions,
            $values->retentionDays,
            $values->sendReceipt,
            $values->privacyPolicyPageId,
            $values->leadEvent,
            null === $form['deleted'] ? null : StoredTime::read($form['deleted']),
            $form['texts'],
            StoredTime::read($form['dates'][0]),
            StoredTime::read($form['dates'][1]),
        );
    }

    private function storedField(int $id): StoredFormField
    {
        $field = $this->fields[$id];
        $values = $field['values'];

        return new StoredFormField(
            $id,
            $field['form'],
            $field['position'],
            $values->type,
            $values->name,
            $values->required,
            $values->options,
            $field['texts'],
            StoredTime::read($field['dates'][0]),
            StoredTime::read($field['dates'][1]),
        );
    }
}

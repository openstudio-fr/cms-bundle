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

use OpenStudio\CmsBundle\Form\Admin\FieldData;
use OpenStudio\CmsBundle\Form\Admin\FormSettings;
use OpenStudio\CmsBundle\Form\FieldOptions;
use OpenStudio\CmsBundle\Form\RetentionPolicy;
use OpenStudio\CmsBundle\Form\Storage\FieldNameTakenException;
use OpenStudio\CmsBundle\Form\Storage\FieldTexts;
use OpenStudio\CmsBundle\Form\Storage\FieldValues;
use OpenStudio\CmsBundle\Form\Storage\FormCodeTakenException;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\FormTexts;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use OpenStudio\CmsBundle\Form\Storage\StoredFormField;
use OpenStudio\CmsBundle\Partial\Definition\FormPartial;
use OpenStudio\CmsBundle\Partial\PartialCache;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Storage\Transactions;
use TheliaCMS\Page\Admin\CmsActivityLog;

/**
 * Every write to a form goes through here, so no caller can forget what has to
 * travel with a change: the pages showing the form have to stop serving the old
 * one, and the change has to end up in the activity log.
 */
final readonly class CmsFormWriter
{
    public function __construct(
        private FormRows $rows,
        private PartialCache $cache,
        private CmsActivityLog $activityLog,
        private Transactions $transactions,
    ) {
    }

    /**
     * @param StoredForm|null $form the form to change, null to add one
     *
     * @return int the id of the form
     *
     * @throws \DomainException when the code is already taken by another form
     */
    public function save(?StoredForm $form, string $locale, FormSettings $settings): int
    {
        $values = new FormValues(
            code: $settings->code,
            active: $settings->active,
            recipients: $settings->recipients,
            storeSubmissions: $settings->storeSubmissions,
            retentionDays: RetentionPolicy::normalize($settings->retentionDays),
            sendReceipt: $settings->sendReceipt,
            privacyPolicyPageId: $settings->privacyPolicyPageId,
            leadEvent: $settings->leadEvent,
        );
        $texts = [$locale => new FormTexts(
            $settings->title,
            $settings->description,
            $settings->submitLabel,
            $settings->successMessage,
            $settings->legalNotice,
            $settings->receiptSubject,
            $settings->receiptBody,
        )];

        try {
            $id = $this->transactions->run(function () use ($form, $values, $texts): int {
                if (null === $form) {
                    return $this->rows->addForm($values, $texts);
                }

                $this->rows->changeForm($form->id, $values, $texts);

                return $form->id;
            });
        } catch (FormCodeTakenException $exception) {
            // Backed by the unique index: two administrators saving the same code at once get the message, not an error page.
            throw new \DomainException('Another form already uses this code.', 0, $exception);
        }

        $this->afterWrite(null === $form ? 'CREATE' : 'UPDATE', $id, \sprintf('CMS form "%s" saved', $settings->code));

        return $id;
    }

    /**
     * Forms go to a soft delete like pages: a page may still be pointing at
     * this one, and its submissions are records somebody may have to answer
     * for.
     */
    public function delete(StoredForm $form): void
    {
        $this->transactions->run(fn () => $this->rows->binForm($form->id));

        $this->afterWrite('DELETE', $form->id, \sprintf('CMS form "%s" deleted', $form->code));
    }

    /**
     * @param StoredFormField|null $field the field to change, null to add one
     *
     * @return int the id of the field
     *
     * @throws \DomainException when the name is already used by another field
     */
    public function saveField(StoredForm $form, ?StoredFormField $field, string $locale, FieldData $data): int
    {
        $values = new FieldValues($data->type->value, $data->name, $data->required, (new FieldOptions(rows: $data->rows))->encode());
        $texts = [$locale => new FieldTexts($data->label, $data->placeholder, $data->help, $data->type->hasChoices() ? $data->choices : null)];

        try {
            $id = $this->transactions->run(function () use ($form, $field, $values, $texts): int {
                if (null === $field) {
                    return $this->rows->addField($form->id, $this->rows->nextFieldPosition($form->id), $values, $texts);
                }

                $this->rows->changeField($field->id, $values, $texts);

                return $field->id;
            });
        } catch (FieldNameTakenException $exception) {
            throw new \DomainException('Another field of this form already uses this name.', 0, $exception);
        }

        $this->afterWrite(
            null === $field ? 'CREATE' : 'UPDATE',
            $form->id,
            \sprintf('CMS form "%s": field "%s" saved', $form->code, $data->name),
        );

        return $id;
    }

    public function deleteField(StoredForm $form, StoredFormField $field): void
    {
        $this->transactions->run(fn () => $this->rows->removeField($form->id, $field->id));

        $this->afterWrite('DELETE', $form->id, \sprintf('CMS form "%s": field "%s" removed', $form->code, $field->name));
    }

    /**
     * Moves a field one slot up or down.
     */
    public function moveField(StoredForm $form, StoredFormField $field, int $direction): void
    {
        $ids = array_map(static fn (StoredFormField $each): int => $each->id, $this->rows->fields($form->id));
        $offset = array_search($field->id, $ids, true);

        if (!\is_int($offset)) {
            return;
        }

        $target = $offset + ($direction < 0 ? -1 : 1);

        if ($target < 0 || $target >= \count($ids)) {
            return;
        }

        [$ids[$offset], $ids[$target]] = [$ids[$target], $ids[$offset]];

        $this->transactions->run(fn () => $this->rows->arrangeFields($form->id, array_combine($ids, range(1, \count($ids)))));

        $this->afterWrite('UPDATE', $form->id, \sprintf('CMS form "%s": field "%s" moved', $form->code, $field->name));
    }

    /**
     * A form is rendered as a dynamic block, and those are cached per settings.
     * Without this, a field added in the back office would appear on the site
     * whenever the fragment happened to expire.
     */
    private function afterWrite(string $action, int $formId, string $message): void
    {
        $this->transactions->afterCommit(function () use ($action, $formId, $message): void {
            $this->cache->invalidate(FormPartial::NAME);
            $this->activityLog->record($action, $formId, $message, CmsResources::FORM);
        });
    }
}

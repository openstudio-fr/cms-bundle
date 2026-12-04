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

use OpenStudio\CmsBundle\Form\FieldChoices;
use OpenStudio\CmsBundle\Form\FieldOptions;
use OpenStudio\CmsBundle\Form\FieldType;
use OpenStudio\CmsBundle\Form\RetentionPolicy;
use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use OpenStudio\CmsBundle\Form\Storage\StoredFormField;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Locale\EditedLocale;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Form back office: the list of forms, and one screen per form holding its
 * fields and the form of a single field.
 *
 * Same shape as the menu screens — resolve the input, hand every write to the
 * writer, redirect.
 */
#[Route('/admin/cms/forms', name: 'admin.cms.forms.')]
final readonly class CmsFormAdminController
{
    private const string LIST_TEMPLATE = '@TheliaCMSModule/backOffice/default-twig/forms/list.html.twig';
    private const string EDIT_TEMPLATE = '@TheliaCMSModule/backOffice/default-twig/forms/edit.html.twig';

    public function __construct(
        private Environment $twig,
        private FormFactoryInterface $forms,
        private UrlGeneratorInterface $urls,
        private AdminControllerSupport $support,
        private CmsFormRepository $repository,
        private CmsFormWriter $writer,
        private Languages $languages,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $lang = $this->languages->edited($request);

        return new Response($this->twig->render(self::LIST_TEMPLATE, [
            'forms' => $this->repository->forms($lang->locale),
            'edit_locale' => $lang->locale,
            'may_write' => $this->mayWrite(AccessLevel::Create),
            'may_read_answers' => $this->mayReadAnswers(),
        ]));
    }

    #[Route('/new', name: 'create', methods: ['GET', 'POST'], priority: 1)]
    public function create(Request $request): Response
    {
        $this->denyUnless(AccessLevel::Create);

        $lang = $this->languages->edited($request);
        $form = $this->settingsForm(null, $lang);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $id = $this->saveSettings($form, null, $lang);

            if (null !== $id) {
                return $this->backToEdit($id, $lang);
            }
        }

        return new Response($this->twig->render(self::EDIT_TEMPLATE, [
            'cms_form' => null,
            'cms_form_title' => null,
            'settings_form' => $form->createView(),
            'rows' => [],
            'field_form' => null,
            'edited_field' => null,
            'edit_locale' => $lang->locale,
            'may_write' => true,
            'may_create' => true,
            'may_delete' => false,
            'may_read_answers' => false,
            'submission_count' => 0,
        ]));
    }

    #[Route('/{id}', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        $record = $this->formOrFail($id);
        $lang = $this->languages->edited($request);
        $form = $this->settingsForm($record, $lang);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $this->saveSettings($form, $record, $lang)) {
            return $this->backToEdit($id, $lang);
        }

        return $this->screen($record, $lang, $form);
    }

    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, int $id): Response
    {
        $this->denyUnless(AccessLevel::Delete);

        $this->writer->delete($this->formOrFail($id));

        return $this->support->redirectInLanguage('admin.cms.forms.list', $this->languages->edited($request)->locale);
    }

    /**
     * Adds a field, or saves the one being edited. Both live on the form screen,
     * so both come back to it.
     */
    #[Route('/{id}/fields/{fieldId}', name: 'field_save', requirements: ['id' => '\d+', 'fieldId' => '\d+|new'], methods: ['GET', 'POST'])]
    public function saveField(Request $request, int $id, string $fieldId): Response
    {
        $record = $this->formOrFail($id);
        $lang = $this->languages->edited($request);
        $field = 'new' === $fieldId ? null : $this->fieldOrFail($record, (int) $fieldId);

        $form = $this->fieldForm($record, $lang, $field);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->denyUnless(null === $field ? AccessLevel::Create : AccessLevel::Update);

            try {
                $this->writer->saveField($record, $field, $lang->locale, $this->fieldData($form));

                return $this->backToEdit($id, $lang);
            } catch (\DomainException $exception) {
                $form->get('name')->addError(new FormError($this->support->translate($exception->getMessage())));
            }
        }

        return $this->screen($record, $lang, null, $form, $field);
    }

    #[Route('/{id}/fields/{fieldId}/delete', name: 'field_delete', requirements: ['id' => '\d+', 'fieldId' => '\d+'], methods: ['POST'])]
    public function deleteField(Request $request, int $id, int $fieldId): Response
    {
        $this->denyUnless(AccessLevel::Delete);

        $record = $this->formOrFail($id);
        $this->writer->deleteField($record, $this->fieldOrFail($record, $fieldId));

        return $this->backToEdit($id, $this->languages->edited($request));
    }

    #[Route('/{id}/fields/{fieldId}/move/{direction}', name: 'field_move', requirements: ['id' => '\d+', 'fieldId' => '\d+', 'direction' => 'up|down'], methods: ['POST'])]
    public function moveField(Request $request, int $id, int $fieldId, string $direction): Response
    {
        $this->denyUnless(AccessLevel::Update);

        $record = $this->formOrFail($id);
        $this->writer->moveField($record, $this->fieldOrFail($record, $fieldId), 'up' === $direction ? -1 : 1);

        return $this->backToEdit($id, $this->languages->edited($request));
    }

    private function screen(
        StoredForm $record,
        Language $lang,
        ?FormInterface $settingsForm = null,
        ?FormInterface $fieldForm = null,
        ?StoredFormField $editedField = null,
    ): Response {
        $locale = $lang->locale;
        $rows = $this->repository->fieldRows($record, $locale);

        return new Response($this->twig->render(self::EDIT_TEMPLATE, [
            'cms_form' => $record,
            'cms_form_title' => $record->textIn($locale)->title,
            'settings_form' => ($settingsForm ?? $this->settingsForm($record, $lang))->createView(),
            'rows' => $rows,
            'field_form' => ($fieldForm ?? $this->fieldForm($record, $lang, null))->createView(),
            'edited_field' => $editedField,
            'edit_locale' => $locale,
            'may_write' => $this->mayWrite(AccessLevel::Update),
            'may_create' => $this->mayWrite(AccessLevel::Create),
            'may_delete' => $this->mayWrite(AccessLevel::Delete),
            'may_read_answers' => $this->mayReadAnswers(),
            'submission_count' => $this->repository->submissionCount($record),
        ]));
    }

    private function settingsForm(?StoredForm $record, Language $lang): FormInterface
    {
        $locale = $lang->locale;
        $texts = $record?->textIn($locale);

        return $this->forms->create(CmsFormType::class, [
            'code' => $record?->code,
            'active' => null === $record || $record->active,
            'recipients' => $record?->recipients,
            'storeSubmissions' => null === $record || $record->storeSubmissions,
            'retentionDays' => $record->retentionDays ?? RetentionPolicy::DEFAULT_DAYS,
            'sendReceipt' => true === $record?->sendReceipt,
            'privacyPolicyPageId' => $record?->privacyPolicyPageId,
            'leadEvent' => null === $record || $record->leadEvent,
            'title' => $texts?->title,
            'description' => $texts?->description,
            'submitLabel' => $texts?->submitLabel,
            'successMessage' => $texts?->successMessage,
            'legalNotice' => $texts?->legalNotice,
            'receiptSubject' => $texts?->receiptSubject,
            'receiptBody' => $texts?->receiptBody,
        ], [
            'page_source' => $this->pageSource($locale),
            // Explicit: this form is also rendered on the screen editing a
            // single field, whose URL it must not post to.
            'action' => null === $record
                ? $this->urls->generate('admin.cms.forms.create', [EditedLocale::PARAMETER => $lang->locale])
                : $this->urls->generate('admin.cms.forms.edit', ['id' => $record->id, EditedLocale::PARAMETER => $lang->locale]),
        ]);
    }

    /**
     * The address of the search the privacy policy page is picked with, where the host has the screen of the pickers;
     * without it the page is a plain number.
     */
    private function pageSource(string $locale): ?string
    {
        try {
            return $this->urls->generate('admin.cms.partials.sources.pages', ['locale' => $locale]);
        } catch (RouteNotFoundException) {
            return null;
        }
    }

    private function fieldForm(StoredForm $record, Language $lang, ?StoredFormField $field): FormInterface
    {
        $locale = $lang->locale;
        $texts = $field?->textIn($locale);
        $options = FieldOptions::decode($field?->options);

        return $this->forms->create(CmsFormFieldType::class, [
            'type' => FieldType::fromStorage($field?->type)->value,
            'name' => $field?->name,
            'label' => $texts?->label,
            'required' => true === $field?->required,
            'placeholder' => $texts?->placeholder,
            'help' => $texts?->help,
            'choices' => $texts?->choices,
            'rows' => $options->rows,
        ], [
            'action' => $this->urls->generate('admin.cms.forms.field_save', [
                'id' => $record->id,
                'fieldId' => $field->id ?? 'new',
                EditedLocale::PARAMETER => $lang->locale,
            ]),
        ]);
    }

    private function fieldData(FormInterface $form): FieldData
    {
        $data = $form->getData();
        $type = FieldType::fromStorage($data['type']);

        return new FieldData(
            type: $type,
            name: trim((string) $data['name']),
            label: trim((string) $data['label']),
            required: (bool) $data['required'],
            placeholder: trim((string) $data['placeholder']),
            help: trim((string) $data['help']),
            choices: FieldChoices::toText(FieldChoices::parse($data['choices'])),
            rows: (int) $data['rows'],
        );
    }

    /**
     * @return int|null the id of the form saved, null when the code was refused
     */
    private function saveSettings(FormInterface $form, ?StoredForm $record, Language $lang): ?int
    {
        $this->denyUnless(null === $record ? AccessLevel::Create : AccessLevel::Update);

        $data = $form->getData();

        try {
            return $this->writer->save($record, $lang->locale, new FormSettings(
                code: (string) $data['code'],
                active: (bool) $data['active'],
                recipients: trim((string) $data['recipients']),
                storeSubmissions: (bool) $data['storeSubmissions'],
                retentionDays: (int) $data['retentionDays'],
                sendReceipt: (bool) $data['sendReceipt'],
                privacyPolicyPageId: null === $data['privacyPolicyPageId'] ? null : (int) $data['privacyPolicyPageId'],
                leadEvent: (bool) $data['leadEvent'],
                title: trim((string) $data['title']),
                description: trim((string) $data['description']),
                submitLabel: trim((string) $data['submitLabel']),
                successMessage: trim((string) $data['successMessage']),
                legalNotice: trim((string) $data['legalNotice']),
                receiptSubject: trim((string) $data['receiptSubject']),
                receiptBody: trim((string) $data['receiptBody']),
            ));
        } catch (\DomainException $exception) {
            $form->get('code')->addError(new FormError($this->support->translate($exception->getMessage())));

            return null;
        }
    }

    private function formOrFail(int $id): StoredForm
    {
        $record = $this->repository->find($id);

        if (!$record instanceof StoredForm) {
            throw new NotFoundHttpException();
        }

        return $record;
    }

    private function fieldOrFail(StoredForm $record, int $fieldId): StoredFormField
    {
        $field = $this->repository->findField($record, $fieldId);

        if (!$field instanceof StoredFormField) {
            throw new NotFoundHttpException();
        }

        return $field;
    }

    private function mayWrite(AccessLevel $access): bool
    {
        return $this->support->isGranted(CmsResources::FORM, $access);
    }

    private function mayReadAnswers(): bool
    {
        return $this->support->isGranted(CmsResources::FORM_ANSWERS, AccessLevel::View);
    }

    private function denyUnless(AccessLevel $access): void
    {
        $this->support->denyUnless(CmsResources::FORM, $access, 'You are not allowed to change forms.');
    }

    private function backToEdit(int $id, Language $lang): RedirectResponse
    {
        return $this->support->redirectInLanguage('admin.cms.forms.edit', $lang->locale, ['id' => $id]);
    }
}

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

namespace OpenStudio\CmsBundle\Settings\Admin;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\OfferedItemTypes;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Locale\EditedLocale;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Field\FieldDefinition;
use OpenStudio\CmsBundle\Page\Field\InvalidFieldsException;
use OpenStudio\CmsBundle\Page\PageTemplateResolver;
use OpenStudio\CmsBundle\Page\PageTypeCode;
use OpenStudio\CmsBundle\Page\PageTypeDetails;
use OpenStudio\CmsBundle\Page\PageTypeInUseException;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PageTypeTargets;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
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
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The page types of the site, the template each one is displayed with, and
 * each one as a template of pages: its name, its brief, the fields of its
 * pages and its model (docs/adr/0009).
 *
 * Under /admin/cms/settings, so CmsAdminGuard holds it to the settings
 * permission like the rest of the section.
 */
#[Route('/admin/cms/settings/page-types', name: 'admin.cms.settings.page_types.')]
final readonly class PageTypeAdminController
{
    private const string TEMPLATE = '@OpenStudioCms/backOffice/default-twig/settings/page-types.html.twig';

    private const string EDIT_TEMPLATE = '@OpenStudioCms/backOffice/default-twig/settings/page-type-edit.html.twig';

    public function __construct(
        private Environment $twig,
        private FormFactoryInterface $forms,
        private UrlGeneratorInterface $urls,
        private AdminControllerSupport $support,
        private TranslatorInterface $translator,
        private PageTypeRepository $pageTypes,
        private PageTypeWriter $writer,
        private PageTemplateResolver $templates,
        private Languages $languages,
        private CmsPageWriter $pages,
        private OfferedItemTypes $itemTypes,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET', 'POST'])]
    public function list(Request $request): Response
    {
        $form = $this->forms->create(PageTypeCreateType::class, null, [
            'action' => $this->urls->generate('admin.cms.settings.page_types.list'),
        ]);

        $form->handleRequest($request);

        // The right is checked on any submission, before the form is read: a
        // profile that may only look gets a refusal, not a validation error.
        if ($form->isSubmitted()) {
            $this->denyUnless(AccessLevel::Create);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $added = $this->add($request, $form);

            if (null !== $added) {
                return $added;
            }
        }

        $rows = [];
        $pageCounts = $this->pageTypes->pageCountsByType();
        $models = $this->pageTypes->modelIds();
        $locale = $this->languages->edited($request)->locale;

        foreach ($this->pageTypes->allDetails() as $code => $details) {
            $rows[] = [
                'code' => $code,
                'title' => $details->title($locale),
                'fields' => \count($details->fields()),
                'has_brief' => null !== $details->brief(),
                'has_model' => isset($models[$code]),
                'template' => $this->templates->resolve($code),
                'pages' => $pageCounts[$code] ?? 0,
                'deletable' => PageTypeCode::isDeletable($code),
            ];
        }

        return new Response($this->twig->render(self::TEMPLATE, [
            'types' => $rows,
            'form' => $form->createView(),
            'may_create' => $this->support->isGranted(CmsResources::SETTINGS, AccessLevel::Create),
            'may_delete' => $this->support->isGranted(CmsResources::SETTINGS, AccessLevel::Delete),
        ]));
    }

    #[Route('/{code}/delete', name: 'delete', requirements: ['code' => PageTypeCode::ROUTE_REQUIREMENT], methods: ['POST'])]
    public function delete(Request $request, string $code): Response
    {
        $this->denyUnless(AccessLevel::Delete);

        if (!PageTypeCode::isDeletable($code) || !$this->pageTypes->exists($code)) {
            throw new NotFoundHttpException();
        }

        try {
            $this->writer->delete($code);
        } catch (PageTypeInUseException $exception) {
            $this->support->flash($request, 'danger', $this->support->translate(
                0 < $exception->items
                    ? 'The type "%code%" is still used by %count% page(s), the bin included, and by %items% item(s) of the shop. Give them another type first.'
                    : 'The type "%code%" is still used by %count% page(s), the bin included. Give them another type first.',
                ['%code%' => $code, '%count%' => $exception->pages, '%items%' => $exception->items],
            ));

            return $this->backToList();
        }

        $this->support->flash($request, 'success', $this->support->translate('The page template has been deleted.'));

        return $this->backToList();
    }

    /**
     * The type as a template: its name, description and brief on the left,
     * its fields and its model beside.
     */
    #[Route('/{code}', name: 'edit', requirements: ['code' => PageTypeCode::ROUTE_REQUIREMENT], methods: ['GET', 'POST'])]
    public function edit(Request $request, string $code): Response
    {
        $details = $this->typeOrFail($code);
        $lang = $this->languages->edited($request);
        $form = $this->settingsForm($details, $lang);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->denyUnless(AccessLevel::Update);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $text = trim((string) ($data['briefText'] ?? ''));

            $this->writer->describe(
                $code,
                $lang->locale,
                $data['title'] ?? null,
                $data['description'] ?? null,
                '' === $text ? null : new Brief($text, self::blankToNull($data['briefTone'] ?? null), self::blankToNull($data['briefAudience'] ?? null)),
                instructions: $data['instructions'] ?? null,
            );

            if ($form->has('appliesTo')) {
                $this->applyTo($details, array_values((array) $data['appliesTo']));
            }
            $this->support->flash($request, 'success', $this->support->translate('The page template is saved.'));

            return $this->backToEdit($code, $lang);
        }

        return $this->screen($details, $lang, $form, $this->fieldForm($details, $lang, null), null);
    }

    /**
     * Adds a field, or saves the one being edited. Both live on the screen of
     * the type, so both come back to it.
     */
    #[Route('/{code}/fields/{field}', name: 'field_save', requirements: ['code' => PageTypeCode::ROUTE_REQUIREMENT, 'field' => '[a-z][a-z0-9_]*'], methods: ['GET', 'POST'])]
    public function saveField(Request $request, string $code, string $field): Response
    {
        $details = $this->typeOrFail($code);
        $lang = $this->languages->edited($request);
        $existing = 'new' === $field ? null : ($details->fields()->find($field) ?? throw new NotFoundHttpException());

        $form = $this->fieldForm($details, $lang, $existing);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->denyUnless(AccessLevel::Update);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->writer->saveField($code, $existing?->code, $lang->locale, PageTypeFieldType::definition((array) $form->getData(), $existing?->code));

                return $this->backToEdit($code, $lang);
            } catch (InvalidFieldsException $exception) {
                foreach ($exception->translated($this->translator) as $problem) {
                    $form->addError(new FormError($problem));
                }
            }
        }

        return $this->screen($details, $lang, $this->settingsForm($details, $lang), $form, $existing);
    }

    #[Route('/{code}/fields/{field}/delete', name: 'field_delete', requirements: ['code' => PageTypeCode::ROUTE_REQUIREMENT, 'field' => '[a-z][a-z0-9_]*'], methods: ['POST'])]
    public function deleteField(Request $request, string $code, string $field): Response
    {
        $this->denyUnless(AccessLevel::Update);
        $details = $this->typeOrFail($code);

        if (null === $details->fields()->find($field)) {
            throw new NotFoundHttpException();
        }

        $this->writer->deleteField($code, $field);

        return $this->backToEdit($code, $this->languages->edited($request));
    }

    #[Route('/{code}/fields/{field}/move/{direction}', name: 'field_move', requirements: ['code' => PageTypeCode::ROUTE_REQUIREMENT, 'field' => '[a-z][a-z0-9_]*', 'direction' => 'up|down'], methods: ['POST'])]
    public function moveField(Request $request, string $code, string $field, string $direction): Response
    {
        $this->denyUnless(AccessLevel::Update);
        $this->typeOrFail($code);

        $this->writer->moveField($code, $field, 'up' === $direction ? -1 : 1);

        return $this->backToEdit($code, $this->languages->edited($request));
    }

    /**
     * Creates the model of the type and opens its content, where the demo
     * is written like any page: from a brief, or by hand.
     */
    #[Route('/{code}/model', name: 'model', requirements: ['code' => PageTypeCode::ROUTE_REQUIREMENT], methods: ['POST'])]
    public function createModel(Request $request, string $code): Response
    {
        $this->denyUnless(AccessLevel::Update);
        $details = $this->typeOrFail($code);
        $lang = $this->languages->edited($request);

        $modelId = $this->pageTypes->modelOf($code)->id ?? $this->pages->createModel(
            $code,
            $lang->locale,
            $this->support->translate('%type% (model)', ['%type%' => $details->title($lang->locale)]),
        );

        return new RedirectResponse($this->modelAddress($modelId, $lang));
    }

    private function screen(PageTypeDetails $details, Language $lang, FormInterface $settingsForm, FormInterface $fieldForm, ?FieldDefinition $editedField): Response
    {
        $locale = $lang->locale;
        $fields = $details->fields()->fields;
        $rows = [];

        foreach ($fields as $index => $field) {
            $rows[] = [
                'field' => $field,
                'label' => $field->label($locale),
                'has_label' => isset($field->labels[$locale]),
                'can_move_up' => $index > 0,
                'can_move_down' => $index < \count($fields) - 1,
            ];
        }

        $model = $this->pageTypes->modelOf($details->code);

        return new Response($this->twig->render(self::EDIT_TEMPLATE, [
            'type' => $details,
            'type_title' => $details->title($locale),
            'rows' => $rows,
            'settings_form' => $settingsForm->createView(),
            'field_form' => $fieldForm->createView(),
            'edited_field' => $editedField,
            'model' => $model,
            'pages' => $this->pageTypes->countPagesOfType($details->code),
            'template' => $this->templates->resolve($details->code),
            'edit_locale' => $locale,
            'may_update' => $this->support->isGranted(CmsResources::SETTINGS, AccessLevel::Update),
        ]));
    }

    /**
     * A kind of item the template applies to and this site does not offer today (the stores while their module is off) is
     * not on the form: it stays.
     *
     * @param list<string> $ticked
     */
    private function applyTo(PageTypeDetails $details, array $ticked): void
    {
        $asked = [PageTypeTargets::PAGE, ...array_map(static fn (CatalogueItemType $type): string => $type->value, $this->itemTypes->all())];
        $held = $details->targets()->toArray();
        $targets = PageTypeTargets::fromArray([...$ticked, ...array_diff($held, $asked)]);

        if ($targets->toArray() !== $held) {
            $this->writer->applyTo($details->code, $targets);
        }
    }

    private function settingsForm(PageTypeDetails $details, Language $lang): FormInterface
    {
        $locale = $lang->locale;

        return $this->forms->create(PageTypeEditType::class, [
            'title' => $details->titles[$locale] ?? null,
            'description' => $details->descriptions[$locale] ?? null,
            'briefText' => $details->briefText,
            'briefTone' => $details->briefTone,
            'briefAudience' => $details->briefAudience,
            'instructions' => $details->instructions,
            'appliesTo' => $details->targets()->toArray(),
        ], [
            // The default type is a bare code every page falls back to: it is not opened to anything else.
            'item_types' => PageTypeCode::DEFAULT === $details->code ? [] : $this->itemTypes->all(),
            'action' => $this->urls->generate('admin.cms.settings.page_types.edit', ['code' => $details->code, EditedLocale::PARAMETER => $lang->locale]),
        ]);
    }

    private function fieldForm(PageTypeDetails $details, Language $lang, ?FieldDefinition $field): FormInterface
    {
        return $this->forms->create(PageTypeFieldType::class, null === $field ? ['kind' => 'text'] : [
            'kind' => $field->kind->value,
            'label' => $field->labels[$lang->locale] ?? null,
            'code' => $field->code,
            'unit' => $field->unit,
            'choices' => implode("\n", $field->choices),
            'min' => null === $field->min ? null : (string) $field->min,
            'max' => null === $field->max ? null : (string) $field->max,
            'translated' => $field->translated,
            'required' => $field->required,
        ], [
            'existing' => null !== $field,
            'action' => $this->urls->generate('admin.cms.settings.page_types.field_save', [
                'code' => $details->code,
                'field' => $field->code ?? 'new',
                EditedLocale::PARAMETER => $lang->locale,
            ]),
        ]);
    }

    /**
     * The content editor where the host serves it, else the settings of the model page.
     */
    private function modelAddress(int $modelId, Language $lang): string
    {
        $parameters = ['id' => $modelId, EditedLocale::PARAMETER => $lang->locale];

        try {
            return $this->urls->generate('admin.cms.pages.content.edit', $parameters);
        } catch (RouteNotFoundException) {
            return $this->urls->generate('admin.cms.pages.edit', $parameters);
        }
    }

    private function typeOrFail(string $code): PageTypeDetails
    {
        if (!$this->pageTypes->exists($code)) {
            throw new NotFoundHttpException();
        }

        return $this->pageTypes->details($code);
    }

    private function backToEdit(string $code, Language $lang): RedirectResponse
    {
        return $this->support->redirectInLanguage('admin.cms.settings.page_types.edit', $lang->locale, ['code' => $code]);
    }

    private static function blankToNull(?string $value): ?string
    {
        return null === $value || '' === trim($value) ? null : trim($value);
    }

    private function add(Request $request, FormInterface $form): ?RedirectResponse
    {
        $code = (string) $form->get('code')->getData();

        if ($this->pageTypes->exists($code)) {
            $form->get('code')->addError(new FormError($this->support->translate('This type exists already.')));

            return null;
        }

        $this->writer->add($code);
        $this->support->flash($request, 'success', $this->support->translate('The page template has been added.'));

        return $this->backToList();
    }

    private function backToList(): RedirectResponse
    {
        return $this->support->redirect('admin.cms.settings.page_types.list');
    }

    private function denyUnless(AccessLevel $access): void
    {
        $this->support->denyUnless(CmsResources::SETTINGS, $access, 'You are not allowed to change these settings.');
    }
}

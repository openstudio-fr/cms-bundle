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

namespace OpenStudio\CmsBundle\Page\Admin;

use OpenStudio\CmsBundle\Address\SiteBase;
use OpenStudio\CmsBundle\Content\Editing\StaleDraftException;
use OpenStudio\CmsBundle\Content\Kind\ContentKinds;
use OpenStudio\CmsBundle\Http\Admin\AdminAssets;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Http\Admin\DraftNotice;
use OpenStudio\CmsBundle\Locale\EditedLocale;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Media\Admin\ImageUploads;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Media\MediaKind;
use OpenStudio\CmsBundle\Notice\NativeContentBanner;
use OpenStudio\CmsBundle\Page\CmsUrlService;
use OpenStudio\CmsBundle\Page\Document\PageDocumentFormat;
use OpenStudio\CmsBundle\Page\Field\InvalidFieldsException;
use OpenStudio\CmsBundle\Page\Field\PageFields;
use OpenStudio\CmsBundle\Page\FixedAddressException;
use OpenStudio\CmsBundle\Page\PageTagRepository;
use OpenStudio\CmsBundle\Page\PageTypeCode;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\ReservedSlugException;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Page tree back office. The controller only resolves input, delegates the
 * write to CmsPageWriter and redirects; nothing is persisted here.
 */
#[Route('/admin/cms/pages', name: 'admin.cms.pages.')]
final readonly class CmsPageAdminController
{
    private const string LIST_TEMPLATE = '@OpenStudioCms/backOffice/default-twig/pages/list.html.twig';
    private const string EDIT_TEMPLATE = '@OpenStudioCms/backOffice/default-twig/pages/edit.html.twig';
    private const string TRASH_TEMPLATE = '@OpenStudioCms/backOffice/default-twig/pages/trash.html.twig';

    public function __construct(
        private CmsSettings $settings,
        private Environment $twig,
        private FormFactoryInterface $forms,
        private UrlGeneratorInterface $urls,
        private AdminControllerSupport $support,
        private TranslatorInterface $translator,
        private CmsPageAdminRepository $pages,
        private CmsPageWriter $writer,
        private Languages $languages,
        private CmsUrlService $addresses,
        private PageListPresenter $listing,
        private NativeContentBanner $nativeContents,
        private CmsMediaLibrary $library,
        private ImageUploads $media,
        private AdminAssets $assets,
        private SiteBase $siteBase,
        private PageTypeRepository $pageTypes,
        private PageTagRepository $tags,
        private PageFields $fields,
        private PageDocumentRows $documentRows,
        private PageOnlineMessage $onlineMessage,
        private PublicationRefusal $refusals,
        private PageParentCheck $parents,
        private ContentKinds $kinds,
        private DraftNotice $notice,
        private PageRows $rows,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $lang = $this->editLang($request);
        $listing = $this->listing->present(PageFilters::fromRequest($request), $lang);
        $mayUpdate = $this->mayChange();
        $mayDelete = $this->support->isGranted(CmsResources::PAGE, AccessLevel::Delete);

        return new Response($this->twig->render(self::LIST_TEMPLATE, [
            ...$listing,
            // A selection is offered only to a profile that may do something to it.
            'bulk' => $this->mayPublish() || $mayUpdate || $mayDelete ? $listing['bulk'] : null,
            'edit_locale' => $lang->locale,
            'native_content_count' => $this->nativeContents->bannerCount(),
            'may_publish' => $this->mayPublish(),
            'may_create' => $this->support->isGranted(CmsResources::PAGE, AccessLevel::Create),
            'may_update' => $mayUpdate,
            'may_delete' => $mayDelete,
        ]));
    }

    /**
     * A blank page; `?page_type=recipe` starts it with that type, and the
     * fields of the type, `?parent=12` under that page (the list of the pages
     * of a page offers it).
     */
    #[Route('/new', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $this->denyUnless(AccessLevel::Create);

        $type = (string) $request->query->get('page_type', '');

        // Only a live page that is no model can hold one; anything else starts at the root.
        $parent = $this->pages->findLive($request->query->getInt('parent'));

        return $this->handleForm($request, $this->unsaved(
            $this->pageTypes->exists($type) && $this->pageTypes->details($type)->appliesToPages() ? $type : PageTypeCode::DEFAULT,
            null !== $parent && 0 === $parent->model ? $parent->id : 0,
        ));
    }

    /**
     * A new page of a type, named as the editor asked: a copy of the model of
     * the type when it has one, a blank page of the type otherwise.
     */
    #[Route('/from-type', name: 'from_type', methods: ['POST'], priority: 1)]
    public function fromType(Request $request): Response
    {
        $this->denyUnless(AccessLevel::Create);
        $lang = $this->editLang($request);
        $code = (string) $request->request->get('page_type', '');

        if (!$this->pageTypes->exists($code) || !$this->pageTypes->details($code)->appliesToPages()) {
            throw new NotFoundHttpException();
        }

        $title = trim((string) $request->request->get('title', ''));

        if ('' === $title) {
            $this->support->flash($request, 'danger', $this->support->translate('Give the new page a title.'));

            return $this->backToList($request);
        }

        $model = $this->pageTypes->modelOf($code);

        $pageId = null !== $model
            ? $this->writer->startFromModel($model->id, $lang->locale, $title)
            : $this->writer->saveDraft(null, $lang->locale, new PageDraft(title: mb_substr($title, 0, 255)), new PageForm(pageType: $code));

        return $this->backToEdit($request, $pageId, $lang);
    }

    /**
     * The address the edit screen offers for a title, a slug and a parent not
     * saved yet, in the language being edited: from the slug when one is typed,
     * from the title otherwise, and the segment the title alone would give, so
     * the screen can say when the address no longer follows the title. Nothing
     * is written: the address changes when the form is saved.
     */
    #[Route('/address-proposal', name: 'address_proposal', methods: ['POST'], priority: 1)]
    public function addressProposal(Request $request): JsonResponse
    {
        $pageId = $request->request->getInt('page');
        $this->denyUnless(0 === $pageId ? AccessLevel::Create : AccessLevel::Update);

        if (0 !== $pageId) {
            $this->livePageOrFail($pageId);
        }

        $title = trim((string) $request->request->get('title', ''));
        $slug = trim((string) $request->request->get('slug', ''));

        if ('' === $title && '' === $slug) {
            return new JsonResponse(['error' => $this->support->translate('Give the page a title first.')], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $locale = $this->editLang($request)->locale;
        // The parent field left empty is the top level: the script posts it as
        // it is, an empty string, which getInt() refuses with a 400.
        $parent = '' === $request->request->getString('parent') ? 0 : $request->request->getInt('parent');

        try {
            $proposal = $this->addresses->propose($pageId, $parent, $locale, $title, '' === $slug ? null : $slug);
            $fromTitle = '' === $title ? null : $this->addresses->propose($pageId, $parent, $locale, $title);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse([
            'segment' => $proposal->segment,
            'address' => $proposal->address,
            'suffixed' => $proposal->suffixed,
            'title_segment' => $fromTitle?->segment,
        ]);
    }

    /**
     * Whether a fixed address typed on the edit screen can be the page's, as
     * the save would decide it, without saving: a fixed address is kept as
     * typed, so it is checked, never regenerated.
     */
    #[Route('/fixed-address-check', name: 'fixed_address_check', methods: ['POST'], priority: 1)]
    public function fixedAddressCheck(Request $request): JsonResponse
    {
        $pageId = $request->request->getInt('page');
        $this->denyUnless(0 === $pageId ? AccessLevel::Create : AccessLevel::Update);

        if (0 !== $pageId) {
            $this->livePageOrFail($pageId);
        }

        try {
            $address = $this->addresses->checkFixedAddress((string) $request->request->get('address', ''), $pageId, $this->editLang($request)->locale);
        } catch (FixedAddressException $exception) {
            return new JsonResponse(['error' => $exception->text->trans($this->translator)], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse(['address' => $address]);
    }

    #[Route('/{id}', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        $page = $this->livePageOrFail($id);

        // A content of a kind has no settings screen: it is written on its content screen.
        if (null !== $this->kinds->of($page)) {
            return $this->support->redirectInLanguage('admin.cms.pages.content.edit', (string) $this->editLang($request)->locale, ['id' => $id]);
        }

        return $this->handleForm($request, $page);
    }

    #[Route('/{id}/publish', name: 'publish', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function publish(Request $request, int $id): Response
    {
        $this->support->denyUnlessMayPublish();
        $lang = $this->editLang($request);

        $this->publishPage($request, $this->livePageOrFail($id), $lang->locale, DraftNotice::posted($request));

        return $this->backToEdit($request, $id, $lang);
    }

    #[Route('/{id}/unpublish', name: 'unpublish', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function unpublish(Request $request, int $id): Response
    {
        $this->support->denyUnlessMayPublish();
        $lang = $this->editLang($request);

        $page = $this->livePageOrFail($id);
        $this->writer->unpublish($page->id, $lang->locale);

        // A content of a kind has no settings screen of its own: it is written on the content screen.
        return null !== $this->kinds->of($page)
            ? $this->support->redirectInLanguage('admin.cms.pages.content.edit', $lang->locale, ['id' => $id])
            : $this->backToEdit($request, $id, $lang);
    }

    #[Route('/{id}/remove-ai-mark', name: 'remove_ai_mark', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function removeAiMark(Request $request, int $id): Response
    {
        $this->denyUnless(AccessLevel::Update);
        $lang = $this->editLang($request);

        try {
            if ($this->writer->removeProvenance($this->livePageOrFail($id)->id, $lang->locale, DraftNotice::posted($request))) {
                $this->support->flash($request, 'success', $this->support->translate('The AI mark has been removed from this page in this language.'));
            }
        } catch (StaleDraftException $stale) {
            $this->support->flash($request, 'danger', $this->notice->refused($stale));
        }

        return $this->backToEdit($request, $id, $lang);
    }

    #[Route('/{id}/visibility', name: 'visibility', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleVisibility(Request $request, int $id): Response
    {
        $this->support->denyUnlessMayPublish();

        $page = $this->livePageOrFail($id);

        try {
            $this->writer->toggleVisibility($page->id);
        } catch (ModelPageSettingException) {
            $this->support->flash($request, 'danger', $this->kinds->of($page)?->notAPage() ?? $this->support->translate('This page is the model of its template: it is never online.'));
        }

        return $this->backToList($request, $id);
    }

    #[Route('/{id}/move/{direction}', name: 'move', requirements: ['id' => '\d+', 'direction' => 'up|down'], methods: ['POST'])]
    public function move(Request $request, int $id, string $direction): Response
    {
        $this->denyUnless(AccessLevel::Update);

        $this->writer->move($this->ordinaryPageOrFail($id)->id, 'up' === $direction ? -1 : 1);

        return $this->backToList($request, $id);
    }

    /**
     * The drop of a drag on the tree: the page goes before, after or inside the
     * page it was dropped on. Answers the list to load again, the branch the
     * page landed in opened, since the script cannot guess what the server made
     * of the move.
     */
    #[Route('/{id}/place', name: 'place', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function place(Request $request, int $id): JsonResponse
    {
        $this->denyUnless(AccessLevel::Update);

        $page = $this->ordinaryPageOrFail($id);
        $target = $this->pages->findOrdinary($request->request->getInt('target'));
        $where = PagePlacement::tryFrom((string) $request->request->get('where'));
        $lang = $this->editLang($request);

        if (null === $target || null === $where) {
            return new JsonResponse(['error' => $this->support->translate('This page is not on the list any more. Load the list again.')], Response::HTTP_CONFLICT);
        }

        $refusal = $this->parents->refusal($id, $where->parentUnder($target->id, $target->parent), $lang->locale);

        if (null !== $refusal) {
            return new JsonResponse(['error' => $this->support->translate($refusal)], Response::HTTP_CONFLICT);
        }

        $this->writer->place($page->id, $target->id, $where);

        // The page in hand is the one of before the move: the list is drawn where the page is now.
        return new JsonResponse(['url' => $this->listing->listShowing($this->pages->findOutOfTheBin($id) ?? $page, PageFilters::fromRequest($request), $lang->locale)]);
    }

    #[Route('/{id}/duplicate', name: 'duplicate', requirements: ['id' => '\\d+'], methods: ['POST'])]
    public function duplicate(Request $request, int $id): Response
    {
        $this->denyUnless(AccessLevel::Create);
        $lang = $this->editLang($request);

        $copyId = $this->writer->duplicate(
            $this->ordinaryPageOrFail($id)->id,
            $lang->locale,
            $this->support->translate('(copy)'),
        );

        return $this->backToEdit($request, $copyId, $lang);
    }

    #[Route('/{id}/set-as-home', name: 'set_as_home', requirements: ['id' => '\\d+'], methods: ['POST'])]
    public function setAsHome(Request $request, int $id): Response
    {
        // What the root of the site shows changes with it.
        $this->support->denyUnlessMayPublish();

        $this->writer->setAsHome($this->ordinaryPageOrFail($id)->id);

        return $this->backToList($request);
    }

    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, int $id): Response
    {
        $this->denyUnless(AccessLevel::Delete);

        $page = $this->livePageOrFail($id);

        try {
            $this->writer->moveToTrash($page->id);
        } catch (ModelPageSettingException) {
            $this->support->flash($request, 'danger', $this->deletionRefusal($page));
        }

        return $this->backToList($request);
    }

    #[Route('/trash', name: 'trash', methods: ['GET'], priority: 1)]
    public function trash(Request $request): Response
    {
        $lang = $this->editLang($request);
        $filters = PageFilters::fromRequest($request);

        return new Response($this->twig->render(self::TRASH_TEMPLATE, [
            'pages' => $this->pages->trash($lang->locale, $filters),
            'search' => $filters->search,
            // The whole bin, not the rows a search left: a badge that counts the
            // matches says the bin holds one page when it holds a hundred.
            'trash_count' => $this->pages->countInTrash(),
            'live_count' => $this->pages->countLive(),
            'edit_locale' => $lang->locale,
            'may_publish' => $this->mayPublish(),
        ]));
    }

    #[Route('/{id}/restore', name: 'restore', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function restore(Request $request, int $id): Response
    {
        // The bin keeps the published content: the branch comes back online.
        $this->support->denyUnlessMayPublish();
        $lang = $this->editLang($request);

        $page = $this->pages->findDeleted($id);

        if (null === $page) {
            throw new NotFoundHttpException();
        }

        try {
            $this->writer->restore($page->id, $lang->locale);
        } catch (\DomainException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }

        return $this->backToList($request);
    }

    /**
     * The settings of a page, or of a page about to be created (`unsaved()`, which holds no id).
     */
    private function handleForm(Request $request, StoredPage $page): Response
    {
        $lang = $this->editLang($request);
        $locale = $lang->locale;
        $isNew = 0 === $page->id;
        $form = $this->buildForm($page, $isNew ? new StoredPageTexts($locale) : $this->rows->textsIn($page->id, $locale), $lang);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->parentHolds($form, $page, $locale)) {
            $this->denyUnless($isNew ? AccessLevel::Create : AccessLevel::Update);

            $wasNew = $isNew;

            try {
                $pageId = $this->save($page, $locale, $form);
                $this->support->flash($request, 'success', $this->support->translate('Settings saved.'));

                // The settings are committed above: a publication refused below leaves them saved.
                if (!$wasNew && $this->asksToPublish($request, $page)) {
                    // The page in hand is the one the form was built from: the message reads the page as saved.
                    $this->publishPage($request, $this->pages->findLive($pageId) ?? $page, $locale, DraftNotice::posted($request));
                }

                return $this->backToEdit($request, $pageId, $lang);
            } catch (InvalidFieldsException $exception) {
                foreach ($exception->translated($this->translator) as $problem) {
                    $form->addError(new FormError($problem));
                }
            } catch (FixedAddressException $exception) {
                $this->addressField($form, 'fixedUrl')->addError(new FormError($exception->text->trans($this->translator)));
            } catch (ReservedSlugException $exception) {
                $this->addressField($form, 'slug')->addError(new FormError($exception->text->trans($this->translator)));
            } catch (\InvalidArgumentException $exception) {
                $this->addressField($form, 'slug')->addError(new FormError($exception->getMessage()));
            }
        }

        $type = $this->pageTypes->details($page->pageType);
        $lastChange = $isNew ? ['author' => null, 'at' => null, 'version' => 0] : $this->pages->lastChange($page, $locale);

        return new Response($this->twig->render(self::EDIT_TEMPLATE, [
            // The list the editor came from, and what carries it to the next
            // screen and through the actions of this one.
            'back_url' => $this->urls->generate('admin.cms.pages.list', [
                EditedLocale::PARAMETER => $lang->locale,
                ...PageFilters::fromReturnParameter((string) $request->query->get(PageFilters::RETURN, ''))->toQueryParams(),
            ]),
            'return_query' => PageFilters::returnQuery($request),
            'is_model' => 1 === $page->model,
            'page_type_title' => $type->title($locale),
            'has_fields' => !$type->fields()->isEmpty(),
            'form' => $form->createView(),
            'page_id' => $isNew ? null : $page->id,
            'status' => $isNew ? PageStatus::Draft : $this->pages->statusOf($page, $locale),
            'edit_locale' => $locale,
            'ai_marked' => !$isNew && $this->pages->isAiMarked($page, $locale),
            'is_home' => $this->isHome($page),
            'preview_url' => $isNew ? null : $this->previewUrl($page, $locale),
            'documents' => $isNew ? [] : $this->documentRows->forPage($page->id, $locale),
            'document_extensions' => PageDocumentFormat::extensions(),
            'document_max_size' => (int) UploadedFile::getMaxFilesize(),
            'document_max_size_label' => PageDocumentSize::human((int) UploadedFile::getMaxFilesize(), $locale),
            'document_max_files' => max(1, (int) \ini_get('max_file_uploads')),
            'may_change' => $this->mayChange(),
            'may_publish' => $this->mayPublish(),
            'may_create' => $this->support->isGranted(CmsResources::PAGE, AccessLevel::Create),
            // Posted by the forms that publish or answer for the draft.
            'draft_version' => $lastChange['version'],
            'draft_notice' => $this->notice->banner($lastChange['author'], $lastChange['at']),
            'may_change_documents' => $this->support->isGranted(CmsResources::PAGE, AccessLevel::Update),
            'may_delete_documents' => $this->support->isGranted(CmsResources::PAGE, AccessLevel::Delete),
            // The browser keeps the script until its version changes.
            'assets_version' => substr(hash('xxh3', implode('', array_map($this->assets->version(...), ['assets/page-address.js', 'assets/media-picker.js', 'assets/page-documents.js', 'assets/page-actions.js']))), 0, 12),
        ]));
    }

    /**
     * Puts the saved content of the page online and says what came of it: the
     * warnings of `warn` mode, the refusals otherwise. Whether it went online.
     */
    private function publishPage(Request $request, StoredPage $page, string $locale, int $readVersion): bool
    {
        try {
            $warnings = $this->writer->publish($page->id, $locale, $readVersion);

            foreach ($warnings as $warning) {
                $this->support->flash($request, 'warning', $warning);
            }

            $this->support->flash($request, 'success', $this->onlineMessage->say($page, $locale));

            return true;
        } catch (StaleDraftException $stale) {
            $this->support->flash($request, 'danger', $this->notice->refused($stale));
        } catch (\Throwable $throwable) {
            foreach ($this->refusals->messages($throwable) ?? throw $throwable as $message) {
                $this->support->flash($request, 'danger', $message);
            }
        }

        return false;
    }

    /**
     * "Save and publish" is posted at the top level of the request, outside the
     * form, and only a page that is not a model can be published.
     */
    private function asksToPublish(Request $request, StoredPage $page): bool
    {
        return $request->request->has('save_and_publish') && 1 !== $page->model && $this->mayPublish();
    }

    private function mayChange(): bool
    {
        return $this->support->isGranted(CmsResources::PAGE, AccessLevel::Update);
    }

    private function mayPublish(): bool
    {
        return $this->support->mayPublish();
    }

    private function isHome(StoredPage $page): bool
    {
        return 0 !== $page->id && $page->id === $this->settings->homePageId();
    }

    /**
     * The address field to put an error on: the form of the home page has none,
     * so the error goes on the form.
     */
    private function addressField(FormInterface $form, string $name): FormInterface
    {
        return $form->has($name) ? $form->get($name) : $form;
    }

    private function buildForm(StoredPage $page, StoredPageTexts $texts, Language $lang): FormInterface
    {
        $locale = $lang->locale;
        $isNew = 0 === $page->id;
        $definitions = $this->fields->definitionsOfStored($page);
        $typeLabels = [];
        $uploadUrl = $this->routeOrNull('admin.cms.media.add');

        foreach ($this->pageTypes->allDetails() as $code => $details) {
            // The page keeps a type that no longer applies to pages; no other page is offered it.
            if (!$details->appliesToPages() && $code !== $page->pageType) {
                continue;
            }

            $title = $details->title($locale);
            $typeLabels[$code] = $title === $code ? $code : \sprintf('%s (%s)', $title, $code);
        }

        return $this->forms->create(CmsPageType::class, [
            'title' => (string) $texts->title,
            // The segment of the address this page owns, not the whole path:
            // the ancestors are prefixed again on save, so showing the path
            // would fold it into the segment on the next save and move the page
            // to `parent/parent-child`.
            'slug' => $isNew ? null : $this->addresses->slugOf($page->id, $locale),
            'fixedUrl' => $isNew ? null : $this->addresses->fixedAddressOf($page->id, $locale),
            'chapo' => $texts->chapo,
            'description' => $texts->description,
            'parent' => $page->parent,
            'pageType' => $page->pageType,
            'tag' => $page->tagId,
            'image' => $page->imageId,
            // A model is never online, whatever an older version of the module
            // or an import left in the row.
            'visible' => 0 !== $page->model ? 0 : $page->visible,
            'titleBand' => $page->titleBand,
            'publishAt' => $page->publishAt,
            'unpublishAt' => $page->unpublishAt,
            'metaTitle' => $texts->metaTitle,
            'metaDescription' => $texts->metaDescription,
            'ogTitle' => $texts->ogTitle,
            'ogDescription' => $texts->ogDescription,
            'ogImage' => $texts->ogImageId,
            'twitterCard' => $texts->twitterCard,
            'canonical' => $texts->canonical,
            'noindex' => $texts->noindex,
            'nofollow' => $texts->nofollow,
            'fields' => $this->fields->valuesFrom($page, $texts, $definitions),
        ], [
            'parent_source' => $this->urls->generate('admin.cms.partials.sources.pages', ['locale' => $locale] + ($isNew ? [] : ['except' => $page->id])),
            'image_picker_url' => $this->routeOrNull('admin.cms.media.picker'),
            'image_upload_url' => $uploadUrl,
            'page_type_choices' => array_map(strval(...), array_keys($typeLabels)),
            'page_type_labels' => $typeLabels,
            'is_model' => 1 === $page->model,
            'may_publish' => $this->mayPublish(),
            'is_home' => $this->isHome($page),
            'field_definitions' => $definitions,
            'field_locale' => $locale,
            'tag_choices' => $this->tags->namesById(),
            // The upload goes where the media screens are served: a host without them offers the picker no upload.
            'allow_image_upload' => null !== $uploadUrl && $this->support->isGranted(CmsResources::MEDIA, AccessLevel::Create),
            'address_proposal_url' => $this->urls->generate('admin.cms.pages.address_proposal', [EditedLocale::PARAMETER => $lang->locale]),
            'fixed_address_check_url' => $this->urls->generate('admin.cms.pages.fixed_address_check', [EditedLocale::PARAMETER => $lang->locale]),
            'page_id' => $page->id,
        ]);
    }

    /**
     * Where the preview of the page goes: its address under the base of the site in this language, so a site under a
     * sub-folder is reached there (Thelia already gives a full address, which stays as it is).
     */
    private function previewUrl(StoredPage $page, string $locale): string
    {
        $path = $this->pages->addressOf($page, $locale);

        return '' === $path ? '' : $this->siteBase->absolute($path, $locale);
    }

    /**
     * The address of a screen another lot serves, null on a host that does not serve it yet.
     */
    private function routeOrNull(string $route): ?string
    {
        try {
            return $this->urls->generate($route);
        } catch (RouteNotFoundException) {
            return null;
        }
    }

    /**
     * The page the form of a new page is built from: what a page created with nothing set holds, at the root or
     * under a parent, of a type. No row stands behind it: its id is 0.
     */
    private function unsaved(string $pageType, int $parent): StoredPage
    {
        return new StoredPage(0, $parent, 0, 1, $pageType, 0, null, 1, null, null, null, null, null, null, null, null, null, null);
    }

    /**
     * The parent is a number the editor typed or picked: the page has to be
     * able to go under it, which the select of the pages used to ensure.
     */
    private function parentHolds(FormInterface $form, StoredPage $page, string $locale): bool
    {
        $refusal = $this->parents->refusal(0 === $page->id ? null : $page->id, (int) $form->get('parent')->getData(), $locale);

        if (null === $refusal) {
            return true;
        }

        $form->get('parent')->addError(new FormError($this->support->translate($refusal)));

        return false;
    }

    /**
     * Saves what the form holds and gives the id of the page. The page in hand is the one the form was built from: it
     * is read, never filled nor saved.
     */
    private function save(StoredPage $page, string $locale, FormInterface $form): int
    {
        $data = $form->getData();

        // The form of the home page has no address field: `slug` and `fixedUrl`
        // are then the stored ones the form was built with, so its address stays.
        return $this->writer->saveDraft(
            0 === $page->id ? null : $page->id,
            $locale,
            new PageDraft(
                title: $data['title'],
                slug: $data['slug'],
                fields: \is_array($data['fields'] ?? null) ? $data['fields'] : [],
            ),
            new PageForm(
                parent: (int) $data['parent'],
                // A disabled field posts nothing: the model keeps its type.
                pageType: $data['pageType'] ?? $page->pageType,
                visible: 0 !== $page->model ? 0 : (int) $data['visible'],
                titleBand: 0 === (int) ($data['titleBand'] ?? 1) ? 0 : 1,
                imageId: $this->chosenImage($data, $locale),
                tagId: null === $data['tag'] ? null : (int) $data['tag'],
                publishAt: $data['publishAt'],
                unpublishAt: $data['unpublishAt'],
                model: $page->model,
                fixedUrl: $this->addresses->normalizeFixedAddress($data['fixedUrl'] ?? null),
                chapo: $data['chapo'],
                description: $data['description'],
                metaTitle: $data['metaTitle'],
                metaDescription: $data['metaDescription'],
                ogTitle: $data['ogTitle'],
                ogDescription: $data['ogDescription'],
                ogImageId: $this->ownedImage($data['ogImage'] ?? null),
                twitterCard: $data['twitterCard'],
                canonical: $data['canonical'],
                noindex: (int) $data['noindex'],
                nofollow: (int) $data['nofollow'],
            ),
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function chosenImage(array $data, string $locale): ?int
    {
        if (($data['imageUpload'] ?? null) instanceof UploadedFile) {
            $stored = $this->media->add([$data['imageUpload']], $locale, imagesOnly: true)->stored;

            if (isset($stored[0])) {
                return $stored[0]->id;
            }
        }

        return $this->ownedImage($data['image'] ?? null);
    }

    /**
     * An id the screen sent is an image of the library of the CMS, or none.
     */
    private function ownedImage(mixed $id): ?int
    {
        $id = (int) $id;

        return $id > 0 && null !== $this->library->ownedImage($id, MediaKind::Image) ? $id : null;
    }

    private function livePageOrFail(int $id): StoredPage
    {
        // `findLive()` answers none for a hidden content whose kind no active module declares.
        return $this->pages->findLive($id) ?? throw new NotFoundHttpException();
    }

    /**
     * An ordinary page, for the actions of the list: a content of a kind or the
     * model of a type is none of them.
     */
    private function ordinaryPageOrFail(int $id): StoredPage
    {
        return $this->pages->findOrdinary($id) ?? throw new NotFoundHttpException();
    }

    /**
     * Why a page that is not an ordinary one is not moved to the bin from the
     * list: a content of a kind is sent there by the module that owns it.
     */
    private function deletionRefusal(StoredPage $page): string
    {
        $kind = $this->kinds->of($page);

        if (null === $kind) {
            return $this->support->translate('This page is the model of its template: it is deleted with its template, under CMS > Page templates, never moved to the bin.');
        }

        return $kind->deletionRefusal() ?? $this->support->translate('This content is deleted from the screens of the module that owns it, never from the pages.');
    }

    private function denyUnless(AccessLevel $access): void
    {
        $this->support->denyUnless(CmsResources::PAGE, $access, 'You are not allowed to change CMS pages.');
    }

    private function editLang(Request $request): Language
    {
        return $this->languages->edited($request);
    }

    /**
     * Back to the listing as the editor had it: same search, same folded
     * branches, same page of results. Moving a page that landed them back on a
     * folded tree would make reordering a subtree a fight with the screen.
     */
    /**
     * Back to the list: the one named by a return parameter when the action was
     * sent from a screen opened from the list, else the one whose filters the
     * action carries itself (the buttons of a row).
     */
    private function backToList(Request $request, ?int $row = null): RedirectResponse
    {
        return $this->support->redirect('admin.cms.pages.list', [
            EditedLocale::PARAMETER => $this->editLang($request)->locale,
            ...$this->returnedFilters($request)->toQueryParams(),
            // The row acted on, where the screen was: a long list loaded again starts from the top.
        ], null === $row ? null : PageListPresenter::rowAnchor($row));
    }

    private function returnedFilters(Request $request): PageFilters
    {
        return $request->query->has(PageFilters::RETURN)
            ? PageFilters::fromReturnParameter((string) $request->query->get(PageFilters::RETURN))
            : PageFilters::fromRequest($request);
    }

    /**
     * Back to the settings, keeping the list the editor came from.
     */
    private function backToEdit(Request $request, int $id, Language $lang): RedirectResponse
    {
        return $this->support->redirectInLanguage('admin.cms.pages.edit', $lang->locale, ['id' => $id, ...PageFilters::returnQuery($request)]);
    }
}

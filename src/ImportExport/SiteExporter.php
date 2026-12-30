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

namespace OpenStudio\CmsBundle\ImportExport;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemKeys;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemTemplate;
use OpenStudio\CmsBundle\Content\Kind\ContentKinds;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchive;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteExport;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use OpenStudio\CmsBundle\Media\Library\MediaTexts;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenuEntry;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Page\Document\PageDocumentStorage;
use OpenStudio\CmsBundle\Page\Document\PageDocumentText;
use OpenStudio\CmsBundle\Page\Field\FieldDefinitions;
use OpenStudio\CmsBundle\Page\Field\PageFields;
use OpenStudio\CmsBundle\Page\PageTypeTargets;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Page\Storage\StoredTag;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use OpenStudio\CmsBundle\Settings\SiteStyles;
use OpenStudio\CmsBundle\Zone\HeaderZone;

/**
 * Writes the content of the site as one JSON document.
 *
 * What it deliberately leaves out is as much part of the design as what it
 * takes:
 *
 * - **form submissions**, because they are what visitors wrote about
 *   themselves, and a starter kit copied onto a laptop is not where they
 *   belong;
 * - **third-party snippets**, because they carry the measurement accounts of
 *   one site, and importing them elsewhere sends that site's traffic to them;
 * - **revisions**, because they are the history of one site, not its content
 *   (the documents of the catalogue items travel without theirs either);
 * - **the files themselves**, of the images, of the documents of the pages and of the fonts,
 *   unless they are asked for (`exportWithFiles()`): the names and the contents
 *   of the images are written down, so that the importing site can point at its
 *   own copies (§2.13).
 */
final readonly class SiteExporter
{
    public function __construct(
        private Languages $languages,
        private CmsSettings $settings,
        private MediaReferences $media,
        private PageAddresses $addresses,
        private MediaLibrary $mediaLibrary,
        private PageDocuments $pageDocuments,
        private PageDocumentStorage $pageDocumentStorage,
        private PageRows $pages,
        private PageContentRows $pageContentRows,
        private PageReportRows $pageReports,
        private ItemContentRows $itemContents,
        private ItemTemplateRows $itemTemplates,
        private PageTypeRows $pageTypes,
        private PageTagRows $tags,
        private MenuRows $menus,
        private FormRows $forms,
        private DocumentMedia $documentMedia,
        private SectionCatalog $catalog,
        private CatalogueItemKeys $itemKeys,
        private ExportingHost $host,
        private SiteStyles $styles,
        private SiteFonts $fonts,
        private ?SiteComponentRepository $components = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function export(): array
    {
        $locales = $this->locales();
        $pages = [];
        $mediaIds = [];

        $pagesInTreeOrder = $this->pages->inTreeOrder();
        $texts = $this->pages->textsOfPages(array_map(static fn (StoredPage $page): int => $page->id, $pagesInTreeOrder));
        $contents = [];

        // By page then language: the order of the rows read is the one the file is written in.
        foreach ($this->pageReports->contentsOutOfTheBin() as $content) {
            $contents[$content->pageId][] = $content;
        }

        $tags = [];

        foreach ($this->tags->all() as $tag) {
            $tags[$tag->id] = $tag;
        }

        foreach ($pagesInTreeOrder as $page) {
            $document = $this->documentOf($page, $locales, $texts[$page->id] ?? [], $contents[$page->id] ?? [], null === $page->tagId ? null : ($tags[$page->tagId] ?? null));
            $pages[] = $document;
            $mediaIds = [...$mediaIds, ...$this->mediaOf($document)];
        }

        $catalogueContents = $this->catalogueContents();

        foreach ($catalogueContents as $document) {
            $mediaIds = [...$mediaIds, ...$this->mediaOf($document)];
        }

        $mediaIds = [...$mediaIds, ...$this->mediaOfComponents()];

        return [
            ...ExportFormat::header($this->host->version(), $locales, new \DateTimeImmutable()),
            'page_types' => $this->pageTypes($locales),
            // Before the pages: a page names the components it is made of.
            'components' => $this->siteComponents(),
            'pages' => $pages,
            'catalogue_contents' => $catalogueContents,
            'menus' => $this->menus($locales),
            'forms' => $this->forms($locales),
            'settings' => $this->settingsDocument(),
            'fonts' => [],
            'media' => $this->mediaDocument($mediaIds),
        ];
    }

    /**
     * The same document, which names besides the file of each image and the documents of each page, and those files.
     */
    public function exportWithFiles(): SiteExport
    {
        $document = $this->export();
        $files = [];

        foreach ($document['media'] as $index => $media) {
            // Gone from the disk: named all the same, and brought by nothing.
            if (null === $media['sha256']) {
                continue;
            }

            $image = $this->mediaLibrary->find($media['id']);
            $source = null === $image ? null : $this->mediaLibrary->pathOf($image);

            if (null === $source) {
                continue;
            }

            $path = SiteArchive::MEDIA.$media['id'].'-'.substr((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $media['file_name']), -200);
            $document['media'][$index]['file'] = $path;
            $files[$path] = $source;
        }

        foreach ($this->pages->inTreeOrder() as $index => $page) {
            $documents = [];

            foreach ($this->pageDocuments->ofPage($page->id) as $attached) {
                if (!$this->pageDocumentStorage->exists($attached->file)) {
                    continue;
                }

                $source = $this->pageDocumentStorage->path($attached->file);
                $path = SiteArchive::DOCUMENTS.$attached->file;
                $files[$path] = $source;
                $documents[] = [
                    'file' => $path,
                    'sha256' => hash_file('sha256', $source),
                    'name' => $attached->originalName,
                    'position' => $attached->position,
                    'translations' => array_map(static fn (PageDocumentText $text): array => ['title' => $text->title, 'description' => $text->description], $attached->texts),
                ];
            }

            $document['pages'][$index]['documents'] = $documents;
        }

        foreach ($this->styles->choices()->fontFiles() as $font) {
            $source = $this->fonts->path($font);

            if (null !== $source) {
                $path = SiteArchive::FONTS.$font;
                $files[$path] = $source;
                $document['fonts'][] = ['name' => $font, 'file' => $path, 'sha256' => hash_file('sha256', $source)];
            }
        }

        return new SiteExport($document, $files);
    }

    /**
     * The document of a single page.
     *
     * @param list<string> $locales
     *
     * @return array<string, mixed>
     */
    public function pageDocument(StoredPage $page, array $locales): array
    {
        $contents = [];

        foreach ($this->pageContentRows->locales($page->id) as $locale) {
            $content = $this->pageContentRows->find($page->id, $locale);

            if (null !== $content) {
                $contents[] = $content;
            }
        }

        usort($contents, static fn (StoredPageContent $one, StoredPageContent $other): int => strcmp($one->locale, $other->locale));

        return $this->documentOf(
            $page,
            $locales,
            $this->pages->textsOfPages([$page->id])[$page->id] ?? [],
            $contents,
            null === $page->tagId ? null : $this->tags->find($page->tagId),
        );
    }

    /**
     * @param list<string>                   $locales
     * @param array<string, StoredPageTexts> $texts    by language
     * @param list<StoredPageContent>        $contents by language
     *
     * @return array<string, mixed>
     */
    private function documentOf(StoredPage $page, array $locales, array $texts, array $contents, ?StoredTag $tag): array
    {
        $document = [
            'uid' => self::pageUid($page->id),
            'parent' => $page->parent > 0 ? self::pageUid($page->parent) : null,
            'position' => $page->position,
            'visible' => 1 === $page->visible,
            'page_type' => $page->pageType,
            'model' => 1 === $page->model,
            // The header zone: hidden, matched on its kind and not on an address it has not.
            'zone' => ContentKinds::MODEL === $page->model && HeaderZone::KIND === $page->contentKind,
            // The kind of a hidden content, `header` for the zone; null for a page.
            'kind' => ContentKinds::MODEL === $page->model ? $page->contentKind : null,
            'title_band' => 0 !== $page->titleBand,
            'fields' => PageFields::decode($page->fields),
            'tag' => $tag?->name,
            'tag_color' => $tag?->color,
            'tag_text_color' => $tag?->textColor,
            'image_id' => $page->imageId,
            'publish_at' => $this->date($page->publishAt),
            'unpublish_at' => $this->date($page->unpublishAt),
            'translations' => [],
            'contents' => [],
        ];

        foreach ($locales as $locale) {
            $text = $texts[$locale] ?? new StoredPageTexts($locale);
            $title = (string) $text->title;

            if ('' === trim($title)) {
                continue;
            }

            $document['translations'][$locale] = [
                'title' => $title,
                'slug' => $this->slugOf($page->id, $locale),
                'fixed_url' => $text->fixedUrl,
                'chapo' => $text->chapo,
                'description' => $text->description,
                'meta_title' => $text->metaTitle,
                'meta_description' => $text->metaDescription,
                'og_title' => $text->ogTitle,
                'og_description' => $text->ogDescription,
                'og_image_id' => $text->ogImageId,
                'twitter_card' => $text->twitterCard,
                'canonical' => $text->canonical,
                'noindex' => 1 === $text->noindex,
                'nofollow' => 1 === $text->nofollow,
                'fields' => PageFields::decode($text->translatedFields),
            ];
        }

        foreach ($contents as $content) {
            $document['contents'][$content->locale] = [
                'draft_document' => $content->draftDocument,
                'draft_html' => $content->draftHtml,
                'draft_provenance' => $content->draftProvenance,
                'published_document' => $content->publishedDocument,
                'published_html' => $content->publishedHtml,
                'published_provenance' => $content->publishedProvenance,
                'published_at' => $this->date($content->publishedAt),
                // Carried because the back office compares it with the
                // publication date to tell whether a page holds unpublished
                // work. Left out, every imported page would claim to have been
                // edited since it went live.
                'updated_at' => $this->date($content->updatedAt),
            ];
        }

        return $document;
    }

    /**
     * The documents of the catalogue items, one entry per item: its type,
     * the key another site finds it by (CatalogueItemKeys) and its contents
     * by locale, in the shape of the contents of a page, with the code of the
     * page template the item follows, null for none.
     *
     * @return list<array<string, mixed>>
     */
    private function catalogueContents(): array
    {
        $items = [];

        foreach ($this->itemContents->all() as $content) {
            $type = CatalogueItemType::tryFrom($content->itemType);

            if (null === $type) {
                continue;
            }

            $index = $type->value.'-'.$content->itemId;
            $items[$index] ??= [
                'type' => $type->value,
                'key' => $this->itemKeys->keyOf($type, $content->itemId),
                'template' => null,
                'contents' => [],
            ];

            $items[$index]['contents'][$content->locale] = [
                'draft_document' => $content->draftDocument,
                'draft_html' => $content->draftHtml,
                'draft_provenance' => $content->draftProvenance,
                'published_document' => $content->publishedDocument,
                'published_html' => $content->publishedHtml,
                'published_provenance' => $content->publishedProvenance,
                'published_at' => $this->date($content->publishedAt),
                'updated_at' => $this->date($content->updatedAt),
            ];
        }

        // An item may follow a template and hold no document yet: it travels as well, after the others.
        foreach ($this->itemTemplates->all() as $link) {
            $type = CatalogueItemType::tryFrom($link->itemType);

            if (null === $type) {
                continue;
            }

            $index = $type->value.'-'.$link->itemId;
            $items[$index] ??= [
                'type' => $type->value,
                'key' => $this->itemKeys->keyOf($type, $link->itemId),
                'template' => null,
                'contents' => [],
            ];
            $items[$index]['template'] = $link->pageType;
            $items[$index]['fields'] = $this->itemFields($link);
        }

        return array_values($items);
    }

    /**
     * The values of the fields of the template of an item, the shared ones once and the others by language, as stored.
     *
     * @return array{draft: array<string, mixed>, published: array<string, mixed>, translations: array<string, array{draft: array<string, mixed>, published: array<string, mixed>}>}
     */
    private function itemFields(StoredItemTemplate $link): array
    {
        // The shared values are the same seen from any language, the one with no value of its own included.
        $shared = $this->itemTemplates->fieldsOf($link->itemType, $link->itemId, '');
        $translations = [];

        foreach ($this->itemTemplates->fieldLocales($link->itemType, $link->itemId) as $locale) {
            $texts = $this->itemTemplates->fieldsOf($link->itemType, $link->itemId, $locale);
            $translations[$locale] = [
                'draft' => PageFields::decode($texts?->draftTranslatedFields),
                'published' => PageFields::decode($texts?->translatedFields),
            ];
        }

        return [
            'draft' => PageFields::decode($shared?->draftFields),
            'published' => PageFields::decode($shared?->fields),
            'translations' => $translations,
        ];
    }

    /**
     * The page types described as templates: a type that is only a code
     * travels with the pages that carry it, as it always has.
     *
     * @param list<string> $locales
     *
     * @return list<array<string, mixed>>
     */
    private function pageTypes(array $locales): array
    {
        $types = [];

        foreach ($this->pageTypes->types() as $type) {
            $fields = FieldDefinitions::fromJson($type->fields);
            $translations = $this->translationsOf($locales, static fn (string $locale): array => ['title' => $type->titleIn($locale), 'description' => $type->descriptionIn($locale)]);

            $targets = PageTypeTargets::fromJson($type->appliesTo);

            if ($targets->isPagesOnly() && $fields->isEmpty() && null === $type->brief && null === $type->instructions && [] === $translations) {
                continue;
            }

            $types[] = [
                'code' => $type->code,
                'brief' => $type->brief,
                'brief_tone' => $type->briefTone,
                'brief_audience' => $type->briefAudience,
                'instructions' => $type->instructions,
                'fields' => $fields->toArray(),
                'applies_to' => $targets->toArray(),
                'translations' => $translations,
            ];
        }

        return $types;
    }

    /**
     * The components the site made, as written, the prototypes marked as
     * such: a page of the export may hold one. A candidate never kept is a
     * call of the ledger, not a component.
     *
     * @return list<array<string, mixed>>
     */
    private function siteComponents(): array
    {
        $prototypes = $this->components?->prototypes() ?? [];

        return array_map(static fn ($component): array => [
            'code' => $component->code,
            'label' => $component->label,
            'description' => $component->description,
            'props' => $component->props,
            'sample' => (object) $component->sample,
            'template' => $component->template,
            'css' => $component->css,
            'provenance' => $component->provenance,
            'status' => \in_array($component->code, $prototypes, true) ? SiteComponentRepository::STATUS_DRAFT : SiteComponentRepository::STATUS_READY,
        ], $this->components?->all() ?? []);
    }

    public static function pageUid(int $id): string
    {
        return 'page-'.$id;
    }

    /**
     * @param list<string> $locales
     *
     * @return list<array<string, mixed>>
     */
    private function menus(array $locales): array
    {
        $menus = [];

        // Shared menus first ('' sorts before any locale): an importer meets
        // the menu a language was detached from before the language.
        foreach ($this->menus->allMenus() as $menu) {
            $menus[] = [
                'code' => $menu->code,
                // '' for the shared menu of the code, the locale for a
                // language that has a menu of its own.
                'locale' => $menu->menuLocale,
                'visible' => $menu->visible,
                'translations' => $this->translationsOf($locales, static fn (string $locale): array => ['title' => $menu->titleIn($locale)]),
                'items' => $this->menuItems($menu->id, $locales),
            ];
        }

        return $menus;
    }

    /**
     * @param list<string> $locales
     *
     * @return list<array<string, mixed>>
     */
    private function menuItems(int $menuId, array $locales): array
    {
        $items = [];
        $entries = $this->menus->entries($menuId);

        // By parent, then position, then id: integers, the port gives position then id.
        usort($entries, static fn (StoredMenuEntry $one, StoredMenuEntry $other): int => [$one->parent, $one->position, $one->id] <=> [$other->parent, $other->position, $other->id]);

        foreach ($entries as $item) {
            $items[] = [
                'uid' => 'item-'.$item->id,
                'parent' => $item->parent > 0 ? 'item-'.$item->parent : null,
                'position' => $item->position,
                'target_type' => $item->targetType,
                // A menu entry pointing at a CMS page travels as the page it
                // points at; one pointing at a content, a folder, a category or
                // a product of the core keeps the raw id, which only means
                // something on a site holding the same catalogue.
                'target' => 'page' === $item->targetType && null !== $item->targetId
                    ? self::pageUid($item->targetId)
                    : null,
                'target_id' => 'page' === $item->targetType ? null : $item->targetId,
                'url' => $item->url,
                'open_new_tab' => $item->openNewTab,
                'visible' => $item->visible,
                'translations' => $this->translationsOf($locales, static fn (string $locale): array => ['label' => $item->labelIn($locale)]),
            ];
        }

        return $items;
    }

    /**
     * @param list<string> $locales
     *
     * @return list<array<string, mixed>>
     */
    private function forms(array $locales): array
    {
        $forms = [];

        // By id, as the file always was: the port gives them by code.
        $live = $this->forms->liveForms();
        usort($live, static fn (StoredForm $one, StoredForm $other): int => $one->id <=> $other->id);

        foreach ($live as $form) {
            $forms[] = [
                'code' => $form->code,
                'active' => $form->active,
                // Recipients travel: a contact form with nobody to write to is
                // not a working form, and the address belongs to the site being
                // set up rather than to the visitor.
                'recipients' => $form->recipients,
                'store_submissions' => $form->storeSubmissions,
                'retention_days' => $form->retentionDays,
                'send_receipt' => $form->sendReceipt,
                'lead_event' => $form->leadEvent,
                'privacy_policy_page' => null !== $form->privacyPolicyPageId
                    ? self::pageUid($form->privacyPolicyPageId)
                    : null,
                'translations' => $this->translationsOf($locales, static function (string $locale) use ($form): array {
                    $text = $form->textIn($locale);

                    return [
                        'title' => $text->title,
                        'description' => $text->description,
                        'submit_label' => $text->submitLabel,
                        'success_message' => $text->successMessage,
                        'legal_notice' => $text->legalNotice,
                        'receipt_subject' => $text->receiptSubject,
                        'receipt_body' => $text->receiptBody,
                    ];
                }),
                'fields' => $this->formFields($form->id, $locales),
            ];
        }

        return $forms;
    }

    /**
     * @param list<string> $locales
     *
     * @return list<array<string, mixed>>
     */
    private function formFields(int $formId, array $locales): array
    {
        $fields = [];

        // By position, then id: the order of the port.
        foreach ($this->forms->fields($formId) as $field) {
            $fields[] = [
                'name' => $field->name,
                'type' => $field->type,
                'position' => $field->position,
                'required' => $field->required,
                'options' => $field->options,
                'translations' => $this->translationsOf($locales, static function (string $locale) use ($field): array {
                    $text = $field->textIn($locale);

                    return [
                        'label' => $text->label,
                        'placeholder' => $text->placeholder,
                        'help' => $text->help,
                        'choices' => $text->choices,
                    ];
                }),
            ];
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsDocument(): array
    {
        $homePageId = (int) $this->settings->homePageId();
        $notFoundPageId = $this->settings->notFoundPageId();
        $maintenancePageId = $this->settings->maintenancePageId();

        return [
            'site_mode' => $this->settings->siteMode()->value,
            'home_page' => $homePageId > 0 ? self::pageUid($homePageId) : null,
            '404_page' => null !== $notFoundPageId ? self::pageUid($notFoundPageId) : null,
            'maintenance_page' => null !== $maintenancePageId ? self::pageUid($maintenancePageId) : null,
            'trash_retention_days' => $this->settings->trashRetentionDays(),
            'http_cache_ttl' => $this->settings->httpCacheTtl(),
            // What the site chose in the place of its theme; the version before stays here.
            'styles' => (object) $this->styles->choices()->values,
            // Left out on purpose: whether the site is under maintenance right
            // now, and the addresses allowed through it. Those describe how one
            // installation is being operated, not what it holds.
        ];
    }

    /**
     * The images the samples of the components of the site show.
     *
     * @return list<int>
     */
    private function mediaOfComponents(): array
    {
        $ids = [];

        foreach ($this->components?->all() ?? [] as $component) {
            $ids = [...$ids, ...DocumentMedia::idsOfValues($this->catalog->find($component->name())?->schema()->props ?? [], $component->sample)];
        }

        return $ids;
    }

    /** The SHA-256 of the stored file, by which another site knows it has it already; null when it is gone. */
    private function contentOf(MediaRecord $image): ?string
    {
        $path = $this->mediaLibrary->pathOf($image);

        return null !== $path && is_file($path) ? (string) hash_file('sha256', $path) : null;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<array<string, mixed>>
     */
    private function mediaDocument(array $ids): array
    {
        $ids = array_values(array_unique($ids));

        if ([] === $ids) {
            return [];
        }

        $media = [];

        sort($ids);

        foreach ($this->mediaLibrary->findMany($ids) as $image) {
            if (null === $image->fileName) {
                continue;
            }

            $media[] = [
                'id' => $image->id,
                'file_name' => $image->fileName,
                'sha256' => $this->contentOf($image),
                'decorative' => $image->decorative,
                'translations' => array_map(static fn (MediaTexts $texts): array => ['title' => $texts->title, 'alt' => $texts->alt, 'caption' => $texts->caption], $image->texts),
            ];
        }

        return $media;
    }

    /**
     * @param array<string, mixed> $document
     *
     * @return list<int>
     */
    private function mediaOf(array $document): array
    {
        $fragments = [];

        foreach ($document['contents'] ?? [] as $content) {
            $fragments[] = $content['published_html'] ?? null;
            $fragments[] = $content['published_css'] ?? null;
            $fragments[] = $content['draft_html'] ?? null;
            $fragments[] = $content['draft_css'] ?? null;
            $fragments[] = $content['draft_document'] ?? null;
            $fragments[] = $content['published_document'] ?? null;
        }

        $ids = $this->media->collect($fragments);

        foreach ($document['contents'] ?? [] as $content) {
            $ids = [...$ids, ...$this->documentMedia->idsIn($content['draft_document'] ?? null), ...$this->documentMedia->idsIn($content['published_document'] ?? null)];
        }

        if (null !== ($document['image_id'] ?? null)) {
            $ids[] = (int) $document['image_id'];
        }

        foreach ($document['translations'] ?? [] as $translation) {
            if (null !== ($translation['og_image_id'] ?? null)) {
                $ids[] = (int) $translation['og_image_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param list<string>                                 $locales
     * @param callable(string): array<string, string|null> $valuesIn the columns of the file by property, in one language
     *
     * @return array<string, array<string, mixed>>
     */
    private function translationsOf(array $locales, callable $valuesIn): array
    {
        $translations = [];

        foreach ($locales as $locale) {
            $values = $valuesIn($locale);
            $hasContent = false;

            foreach ($values as $value) {
                if (null !== $value && '' !== trim((string) $value)) {
                    $hasContent = true;
                }
            }

            if ($hasContent) {
                $translations[$locale] = $values;
            }
        }

        return $translations;
    }

    /**
     * The last segment of the rewritten URL: the ancestors are prepended again
     * by the URL service when the tree is rebuilt on the importing site.
     */
    private function slugOf(int $pageId, string $locale): ?string
    {
        $url = $this->addresses->current($pageId, $locale);

        if (null === $url || '' === $url) {
            return null;
        }

        $segments = explode('/', $url);

        return end($segments) ?: null;
    }

    /**
     * @return list<string>
     */
    private function locales(): array
    {
        return array_map(static fn (Language $language): string => $language->locale, $this->languages->active());
    }

    private function date(?\DateTimeInterface $date): ?string
    {
        return $date?->format(\DATE_ATOM);
    }
}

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

namespace OpenStudio\CmsBundle\Generation\Admin;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentTarget;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Editing\TranslationFreshness;
use OpenStudio\CmsBundle\Content\Editing\TranslationLink;
use OpenStudio\CmsBundle\Content\Editing\TranslationSource;
use OpenStudio\CmsBundle\Content\Kind\ContentKinds;
use OpenStudio\CmsBundle\Content\Site\SiteComponentPermission;
use OpenStudio\CmsBundle\Generation\Alongside;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\GenerationTargets;
use OpenStudio\CmsBundle\Generation\HeaderOutcome;
use OpenStudio\CmsBundle\Generation\PageHeader;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Locale\EditedLocale;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Page\Admin\AccessibilityException;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\EmptyPageContentException;
use OpenStudio\CmsBundle\Page\Admin\HeadingStructureException;
use OpenStudio\CmsBundle\Page\Admin\MissingPageFieldsException;
use OpenStudio\CmsBundle\Page\Admin\ModelPagePublicationException;
use OpenStudio\CmsBundle\Page\Admin\PageContentTargets;
use OpenStudio\CmsBundle\Page\Admin\PageOnlineMessage;
use OpenStudio\CmsBundle\Page\Admin\PlaceholderPageContentException;
use OpenStudio\CmsBundle\Page\Field\InvalidFieldsException;
use OpenStudio\CmsBundle\Page\Field\PageFields;
use OpenStudio\CmsBundle\Page\PageTypeCode;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Preview\PreviewLink;
use OpenStudio\CmsBundle\Zone\HeaderZone;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * A page on the content screen: its fields and the search engine proposal
 * the generator writes along with the document, the component it may make
 * for the page, the model of a type that is never published.
 */
final readonly class PageScreenTarget implements ContentScreenTarget
{
    /**
     * The routes of the screen, by the name the templates ask for. Those of the generator (`generate`, `revise`,
     * `section`, `translate` of `ContentGenerationController`, and the last two, of `CmsPageComponentController`) are
     * served where the host has the AI: a host that does not serve them gets no address for them, and the screen offers
     * none of their forms.
     */
    private const array ROUTES = [
        'generate' => 'admin.cms.pages.content.generate',
        'revise' => 'admin.cms.pages.content.revise',
        'section' => 'admin.cms.pages.content.section',
        'update' => 'admin.cms.pages.content.update',
        'remove' => 'admin.cms.pages.content.remove',
        'restore' => 'admin.cms.pages.content.restore',
        'move' => 'admin.cms.pages.content.move',
        'duplicate' => 'admin.cms.pages.content.duplicate',
        'add' => 'admin.cms.pages.content.add',
        'translate' => 'admin.cms.pages.content.translate',
        'translation' => 'admin.cms.pages.content.translation',
        'publish' => 'admin.cms.pages.content.publish',
        'fields' => 'admin.cms.pages.content.fields',
        'undo' => 'admin.cms.pages.content.undo',
        'redo' => 'admin.cms.pages.content.redo',
        'component_generate' => 'admin.cms.pages.content.component.generate',
        'component_keep' => 'admin.cms.pages.content.component.keep',
    ];

    private const array GENERATOR_ROUTES = ['generate', 'revise', 'section', 'translate', 'component_generate', 'component_keep'];

    /**
     * @param array<string, string> $returnQuery the list the editor came from, carried by every route of the screen
     */
    public function __construct(
        private StoredPage $page,
        private Language $language,
        private UrlGeneratorInterface $urls,
        private AdminControllerSupport $support,
        private CmsPageAdminRepository $pages,
        private CmsPageWriter $pageWriter,
        private ContentWriter $writer,
        private PageContentTargets $contentTargets,
        private GenerationTargets $generationTargets,
        private PreviewLink $previewLinks,
        private TranslationSources $translationSources,
        private TranslationFreshness $freshness,
        private PageTypeRepository $pageTypes,
        private SiteComponentPermission $componentPermission,
        private PageOnlineMessage $onlineMessage,
        private ContentKinds $kinds,
        private PageRows $rows,
        private PageFields $fields,
        private array $returnQuery = [],
    ) {
    }

    public function language(): Language
    {
        return $this->language;
    }

    public function locale(): string
    {
        return $this->language->locale;
    }

    public function screenUrl(): string
    {
        return $this->urls->generate('admin.cms.pages.content.edit', $this->parameters());
    }

    public function subject(): ContentSubject
    {
        $locale = $this->locale();
        $kind = $this->kinds->of($this->page);
        // The header zone keeps the state it has always shown, read from the visibility of its page
        // (hidden, so "unpublished" once online); the other kinds read the content alone.
        $status = null === $kind || HeaderZone::KIND === $kind->code() ? $this->pages->statusOf($this->page, $locale) : $this->pages->statusOfContent($this->page, $locale);
        $parameters = $this->parameters();
        $routes = ['screen' => $this->screenUrl()];

        if (null !== $kind) {
            // A page is taken offline from its settings, which a content of a kind has not.
            $routes['unpublish'] = $this->urls->generate('admin.cms.pages.unpublish', $this->parameters());
        }

        foreach (self::ROUTES as $action => $name) {
            try {
                $routes[$action] = $this->urls->generate($name, $parameters);
            } catch (RouteNotFoundException $missing) {
                if (!\in_array($action, self::GENERATOR_ROUTES, true)) {
                    throw $missing;
                }
            }
        }

        $row = $this->contentTarget()->row();

        return new ContentSubject(
            target: $this->generationTarget(),
            locale: $locale,
            statusLabel: $status->label(),
            statusBadgeClass: $status->badgeClass(),
            backUrl: null === $kind ? $this->urls->generate('admin.cms.pages.edit', $parameters) : $kind->backUrl($this->page->id, $locale),
            // A content of a kind has no settings tab: its settings are those of a page.
            backLabel: null === $kind ? $this->support->translate('Back to settings') : $kind->backLabel(),
            draftPreviewUrl: $this->previewLinks->contentUrlFor($this->page->id, $locale),
            previewUrl: null === $kind ? ($this->pages->addressOf($this->page, $locale) ?: null) : null,
            document: $this->draftDocument(),
            publishHint: null === $kind ? $this->support->translate('Publishing puts the draft online at the address of the page.') : $kind->publishHint(),
            routes: $routes,
            testId: 'cms-page-content',
            translationSources: $this->translationSources(),
            publishable: 1 !== $this->page->model,
            // A content of a kind is no page: its draft is read alone, the page it
            // would be shown on is the business of the module that draws it.
            draftPagePreviewUrl: null === $kind ? $this->previewLinks->urlFor($this->page->id, $locale) : null,
            template: $this->template($locale),
            previousDrafts: $this->writer->previousDrafts($this->contentTarget()),
            translationLink: $this->translationLink(),
            notes: $kind?->notes($this->page->id, $locale) ?? [],
            draftVersion: $row->draftVersion(),
            draftAuthor: $row->draftAuthor(),
            draftChangedAt: $row->updatedAt(),
            fields: $this->fields($locale),
        );
    }

    public function contentTarget(): ContentTarget
    {
        return $this->contentTargets->forPage($this->page->id, $this->locale());
    }

    public function generationTarget(): GenerationTarget
    {
        return $this->generationTargets->forPage($this->page->id, $this->locale());
    }

    public function draftDocument(): ?Document
    {
        return $this->pages->draftDocument($this->page, $this->locale());
    }

    public function draftHtml(): ?string
    {
        return $this->pages->draftHtml($this->page, $this->locale());
    }

    public function translationSources(): array
    {
        return $this->translationSources->forPage($this->page->id, $this->locale());
    }

    public function translationSource(string $sourceLocale): ?TranslationSource
    {
        return $this->translationSources->pageSource($this->page->id, $sourceLocale);
    }

    public function translationLink(): ?TranslationLink
    {
        return $this->freshness->link($this->contentTarget(), fn (string $locale): ContentTarget => $this->contentTargets->forPage($this->page->id, $locale));
    }

    public function followTranslation(string $sourceLocale): bool
    {
        return $this->freshness->follow($this->contentTarget(), $this->contentTargets->forPage($this->page->id, $sourceLocale));
    }

    public function recordTranslation(string $sourceLocale, TranslationSource $source): void
    {
        $this->freshness->record($this->contentTarget(), $sourceLocale, $source);
    }

    /**
     * The generator may make a component of the site for this page when
     * whoever asks may make one; the settings have the last word.
     */
    public function prepare(GenerationRequest $generation): GenerationRequest
    {
        return $generation->withComponentMaking($this->componentPermission->mayMake());
    }

    public function translationHeader(string $sourceLocale): ?PageHeader
    {
        return $this->translationSources->pageHeader($this->page->id, $sourceLocale);
    }

    public function saveAlongside(Alongside $alongside): ?HeaderOutcome
    {
        $locale = $this->locale();

        if (null !== $alongside->fields && [] !== $alongside->fields) {
            $this->pageWriter->saveFields($this->page->id, $locale, $alongside->fields);
        }

        // Only where the page has none in this language.
        if ([] !== $alongside->seo) {
            $this->pageWriter->saveSeo($this->page->id, $locale, $alongside->seo);
        }

        // Only the columns the page holds nothing in, and an address only where
        // the language has none.
        return null === $alongside->header ? null : $this->pageWriter->saveTranslatedHeader($this->page->id, $locale, $alongside->header);
    }

    /**
     * The values of the fields typed on the screen: like the other settings of a page, live as soon as they are saved.
     *
     * @param array<string, mixed> $values
     *
     * @throws InvalidFieldsException when a value is not one its field takes
     */
    public function saveFields(array $values): void
    {
        $this->pageWriter->saveFields($this->page->id, $this->locale(), $values);
    }

    public function nothingToChange(): string
    {
        return $this->support->translate('This page holds nothing to change yet: write it from a brief first.');
    }

    public function invalidWhenPublishing(): string
    {
        return $this->support->translate('The page was not published: its content is no longer valid. Open it in the editor to see what to fix.');
    }

    public function online(): string
    {
        $kind = $this->kinds->of($this->page);

        if (null !== $kind) {
            return $kind->onlineMessage();
        }

        return $this->onlineMessage->say($this->page, $this->locale());
    }

    public function explainRefusal(\Throwable $refusal): ?array
    {
        return match (true) {
            $refusal instanceof HeadingStructureException => [...$refusal->problems, $this->support->translate('The page was not published: fix the heading structure first.')],
            $refusal instanceof AccessibilityException => [...$refusal->problems, $this->support->translate('The page was not published: fix the accessibility problems first.')],
            $refusal instanceof EmptyPageContentException => [$this->support->translate('This page has no content yet: write it from a brief before publishing it.')],
            $refusal instanceof PlaceholderPageContentException => [$this->support->translate('This page still holds the sample text it was created with: write your own before publishing it.')],
            $refusal instanceof ModelPagePublicationException => [$this->support->translate('This page is the model of its type: it is never published. Start a new page from it instead.')],
            $refusal instanceof MissingPageFieldsException => [$this->support->translate('Fill in the fields this type requires before publishing: %fields%.', ['%fields%' => implode(', ', $refusal->labels)])],
            default => null,
        };
    }

    /**
     * @return array<string, int|string>
     */
    private function parameters(): array
    {
        return ['id' => $this->page->id, EditedLocale::PARAMETER => $this->language->locale, ...$this->returnQuery];
    }

    private function fields(string $locale): ?ContentFields
    {
        $definitions = $this->fields->definitionsOfStored($this->page);

        return $definitions->isEmpty() ? null : new ContentFields($definitions, $this->fields->valuesFrom($this->page, $this->rows->textsIn($this->page->id, $locale), $definitions));
    }

    /**
     * The template of pages the page belongs to, named and linked to its
     * settings; nothing for a page of the default type.
     *
     * @return array{label: string, url: string}|null
     */
    private function template(string $locale): ?array
    {
        $code = $this->page->pageType;

        if ('' === $code || PageTypeCode::DEFAULT === $code || !$this->pageTypes->exists($code)) {
            return null;
        }

        return [
            'label' => $this->pageTypes->details($code)->title($locale),
            'url' => $this->urls->generate('admin.cms.settings.page_types.edit', ['code' => $code]),
        ];
    }
}

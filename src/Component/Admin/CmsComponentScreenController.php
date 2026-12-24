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

namespace OpenStudio\CmsBundle\Component\Admin;

use OpenStudio\CmsBundle\Content\Admin\SectionUsageFinder;
use OpenStudio\CmsBundle\Content\InvalidDocumentException;
use OpenStudio\CmsBundle\Content\SectionAvailability;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponentCallers;
use OpenStudio\CmsBundle\Content\Site\SiteComponentPermission;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentSection;
use OpenStudio\CmsBundle\Content\Site\SitePropRows;
use OpenStudio\CmsBundle\Content\Site\ThemeComponentVariants;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSection;
use OpenStudio\CmsBundle\Generation\Admin\PreviewWidths;
use OpenStudio\CmsBundle\Generation\Admin\SectionFormBuilder;
use OpenStudio\CmsBundle\Generation\Component\ComponentCandidates;
use OpenStudio\CmsBundle\Http\Admin\AdminAssets;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Preview\ComponentPreviewLink;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The page of one component of the catalogue, whatever its origin: what it
 * is, how many pages use it, the props it takes. A component made on this
 * site adds what its editor does with it: asking a change, copying, keeping
 * a prototype for the whole site, deleting, its history and its code.
 *
 * The name is the one of the catalogue (`cms:richtext`, `Partial:cms-form`,
 * `Layouts:Subheader:Base`, `Site:IconCards`), in the path as it is: it holds
 * no slash.
 */
#[Route('/admin/cms/components', name: 'admin.cms.components.')]
final readonly class CmsComponentScreenController
{
    public function __construct(
        private Environment $twig,
        private SectionCatalog $catalog,
        private SectionAvailability $availability,
        private SectionUsageFinder $usage,
        private SitePropRows $propRows,
        private ComponentPreviewLink $previews,
        private SiteComponentRepository $components,
        private ComponentCandidates $candidates,
        private SiteComponentCallers $callers,
        private SiteComponentPermission $permission,
        private SectionFormBuilder $forms,
        private AdminControllerSupport $support,
        private Languages $languages,
        private PreviewWidths $previewWidths,
        private ToolkitAddresses $toolkit,
        private AdminAssets $assets,
        private ThemeComponentVariants $variants,
        private TranslatorInterface $translator,
    ) {
    }

    #[Route('/{name}', name: 'show', requirements: ['name' => '[A-Za-z0-9:_-]+'], methods: ['GET'])]
    public function show(string $name, Request $request): Response
    {
        $definition = $this->catalog->find($name) ?? throw new NotFoundHttpException();
        $pages = $this->usage->pageCounts()[$name] ?? 0;
        // The language the frame draws the component in: the one the screens are shown in, when it is a language of
        // the site (Thelia); a host whose requests carry a bare `en` draws it in the language being edited.
        $locale = 1 === preg_match('/^[a-z]{2}_[A-Z]{2}$/', $request->getLocale()) ? $request->getLocale() : $this->languages->edited($request)->locale;

        // The controls of the preview: the props typed here draw the frame and
        // are kept nowhere. A sample the component itself refuses leaves the
        // page without them, and the frame says why.
        try {
            $controls = $this->forms->forComponent($definition, $this->previews->section($name, $locale))->createView();
        } catch (InvalidDocumentException) {
            $controls = null;
        }

        $offeredToPages = isset($this->catalog->offered()[$name]);
        // The languages a page may be written in, named by their locale; the language of the frame is chosen first
        // when the site has it, else the first.
        $languages = array_map(static fn (Language $language): array => ['locale' => $language->locale, 'title' => $language->title], $this->languages->active());
        $defaultLanguage = \in_array($locale, array_column($languages, 'locale'), true) ? $locale : ($languages[0]['locale'] ?? null);

        $parameters = [
            'name' => $name,
            'label' => $definition->label(),
            'description' => $definition->description(),
            'props' => $this->propRows->fromSchema($definition->schema()),
            'pages' => $pages,
            'component' => null,
            'prototype' => false,
            'offered' => $this->availability->isOffered($name) || !$this->availability->canBeDisabled($name),
            'preview_url' => $this->previews->section($name, $locale),
            'preview_widths' => $this->previewWidths->widths(),
            'controls' => $controls,
            'history' => [],
            'in_place' => null,
            'callers' => [],
            'draws' => [],
            'may_vary' => false,
            'variant_refusal' => null,
            'may_make' => false,
            'may_ask' => false,
            // A page takes the component when the site offers it to the pages and
            // the administrator may change pages, as on the content screen.
            'may_add_to_page' => null !== $controls && $offeredToPages && $this->support->isGranted(CmsResources::PAGE, AccessLevel::Update),
            // Its section on the page of the toolkit, which draws the components offered to pages only.
            'toolkit_url' => $offeredToPages ? $this->toolkit->component($name) : null,
            'languages' => $languages,
            'default_language' => $defaultLanguage,
            // The language the pickers of the screen name the pages in: the request carries a bare `en` on a Symfony host.
            'frame_locale' => $locale,
            'assets_version' => substr(hash('xxh3', implode('', array_map($this->assets->version(...), ['assets/component-generator.js', 'assets/component-preview.js', 'assets/section-form.js', 'assets/content-editor.css']))), 0, 12),
        ];

        if ($definition instanceof SiteComponentSection) {
            $code = $definition->component->code;
            // A prototype is offered to nobody until it is kept for the whole site.
            $prototype = SiteComponentRepository::STATUS_DRAFT === $this->components->status($code);

            $parameters = [
                'component' => $definition->component,
                'prototype' => $prototype,
                'offered' => !$prototype && $this->availability->isOffered($name),
                'history' => $this->candidates->history($this->components->idOf($code)),
                // The call whose version is in place, marked in the history.
                'in_place' => $this->components->generationOf($code),
                'callers' => $this->callers->of($code),
                'draws' => $this->drawnBy($definition),
                'may_make' => $this->permission->mayMake(),
                'may_ask' => $this->permission->mayAsk(),
            ] + $parameters;
        }

        if ($definition instanceof ThemeComponentSection) {
            $parameters = [
                'callers' => $this->callers->of($name),
                'may_vary' => $this->permission->mayMake(),
                'variant_refusal' => $this->variantRefusal($definition, $offeredToPages),
            ] + $parameters;
        }

        return new Response($this->twig->render('@OpenStudioCms/backOffice/default-twig/components/show.html.twig', $parameters));
    }

    /**
     * Why no variant can be made, said before a code is typed: a component put
     * away draws nothing inside another.
     */
    private function variantRefusal(ThemeComponentSection $component, bool $offered): ?string
    {
        if (!$offered) {
            return $this->support->translate('This component is no longer offered: a variant would draw nothing. Offer it again to make one.');
        }

        return $this->variants->refusal($component)?->trans($this->translator);
    }

    /**
     * @return list<array{name: string, label: string, known: bool, offered: bool}> the components that one draws
     */
    private function drawnBy(SiteComponentSection $section): array
    {
        $offered = $this->catalog->offered();

        return array_map(function (string $name) use ($offered): array {
            $drawn = $this->catalog->find($name);

            return ['name' => $name, 'label' => $drawn?->label() ?? $name, 'known' => null !== $drawn, 'offered' => isset($offered[$name])];
        }, $this->callers->drawnBy($section->component));
    }
}

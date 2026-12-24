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
use OpenStudio\CmsBundle\Content\Site\InvalidSiteComponentException;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\SiteComponentCallers;
use OpenStudio\CmsBundle\Content\Site\SiteComponentPermission;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentUsage;
use OpenStudio\CmsBundle\Content\Site\SiteComponentValidator;
use OpenStudio\CmsBundle\Content\Site\SitePropReader;
use OpenStudio\CmsBundle\Content\Site\SitePropRows;
use OpenStudio\CmsBundle\Content\Site\ThemeComponentVariants;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSection;
use OpenStudio\CmsBundle\Generation\Admin\CostWording;
use OpenStudio\CmsBundle\Generation\Admin\PreviewWidths;
use OpenStudio\CmsBundle\Generation\Admin\TypedComponentProps;
use OpenStudio\CmsBundle\Generation\Component\ComponentCandidate;
use OpenStudio\CmsBundle\Generation\Component\ComponentCandidates;
use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Http\Admin\AdminAssets;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\DraftRendering;
use OpenStudio\CmsBundle\Preview\ComponentPreviewLink;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The components the site makes in the back office: asked for in a prompt,
 * looked at in the theme, changed by asking again, then kept.
 *
 * A candidate is a row of the ledger: what the generator wrote, never saved
 * anywhere else until the editor keeps it. Seeing them takes the settings
 * permission (CmsAdminGuard holds the path to it); making, changing and
 * keeping one takes the custom code permission too, since a component writes
 * markup and styles shown on every page that uses it.
 *
 * Asking the generator (`admin.cms.components.site.generate`) is a route of
 * the host that has one: the screens draw its forms only where it exists.
 */
#[Route('/admin/cms/components/site', name: 'admin.cms.components.site.')]
final readonly class CmsSiteComponentController
{
    /** The code of a component of the site, as its addresses carry it. */
    private const string CODE = '[A-Z][A-Za-z0-9]{1,39}';

    private const string TEMPLATES = '@OpenStudioCms/backOffice/default-twig/components/site/';

    public function __construct(
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private AdminControllerSupport $support,
        private ComponentCandidates $candidates,
        private SiteComponentRepository $components,
        private SiteComponentValidator $validator,
        private SitePropReader $props,
        private SectionAvailability $availability,
        private SectionUsageFinder $usage,
        private ComponentPreviewLink $previews,
        private SiteComponentUsage $pagesUsing,
        private CmsPageWriter $writer,
        private SiteComponentPermission $permission,
        private SitePropRows $propRows,
        private SiteComponentCallers $callers,
        private SectionCatalog $catalog,
        private TypedComponentProps $typedProps,
        private TranslatorInterface $translator,
        private PreviewWidths $previewWidths,
        private AdminAssets $assets,
        private Languages $languages,
        private CostWording $costs,
        private ThemeComponentVariants $variants,
    ) {
    }

    #[Route('/new', name: 'new', methods: ['GET'])]
    public function new(): Response
    {
        return $this->render('new.html.twig', [
            'may_ask' => $this->permission->mayAsk(),
        ]);
    }

    #[Route('/candidates/{id}', name: 'candidate', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function candidate(int $id, Request $request): Response
    {
        $candidate = $this->candidates->find($id) ?? throw new NotFoundHttpException();
        $kept = $candidate->componentId > 0 ? $this->components->codeOf($candidate->componentId) : null;
        $existingCode = ComponentCandidate::siteCodeOf($candidate->existing);
        $basedOnCode = ComponentCandidate::siteCodeOf($candidate->basedOn);

        return $this->render('candidate.html.twig', [
            'candidate' => $candidate,
            // A link only to a component of the site that is still there.
            'existing_code' => null !== $existingCode && null !== $this->components->find($existingCode) ? $existingCode : null,
            'based_on_code' => null !== $basedOnCode && null !== $this->components->find($basedOnCode) ? $basedOnCode : null,
            'component' => $candidate->component,
            'props' => null === $candidate->component ? [] : $this->propRows->of($candidate->component),
            'preview_url' => null === $candidate->component ? null : $this->previews->candidate($candidate->logId, $this->frameLocale($request)),
            'preview_widths' => $this->previewWidths->widths(),
            'kept_code' => $kept,
            // Whether this version is the one the component holds now.
            'in_place' => null !== $kept && $this->components->generationOf($kept) === $candidate->logId,
            'pages' => null === $kept ? 0 : ($this->usage->pageCounts()['Site:'.$kept] ?? 0),
            'may_make' => $this->mayMake(),
            'may_ask' => $this->permission->mayAsk(),
            'failed' => GenerationHistory::STATUS_DONE !== $candidate->status,
            'figures' => $this->costs->figures($candidate->turns, (string) round($candidate->durationMs / 1000, 1), $candidate->costUsd),
        ]);
    }

    #[Route('/candidates/{id}/keep', name: 'keep', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function keep(int $id, Request $request): Response
    {
        $this->denyUnlessMayMake();

        $candidate = $this->candidates->find($id) ?? throw new NotFoundHttpException();
        $screen = $this->support->redirect('admin.cms.components.site.candidate', ['id' => $id]);

        if (null === $candidate->component) {
            throw new NotFoundHttpException();
        }

        $replacing = $candidate->componentId > 0 ? $this->components->codeOf($candidate->componentId) : null;

        try {
            $component = $this->validator->validate($candidate->component);

            // The pages may have changed since the candidate was written: what
            // they hold now is what the version must still take.
            if (null !== $replacing) {
                $schema = $this->props->read($component->props);

                if ([] !== $breakages = [...$this->pagesUsing->breakages($component, $schema), ...$this->callers->breakages($component, $schema)]) {
                    throw InvalidSiteComponentException::because($breakages);
                }
            }

            $this->components->save($component, SiteComponentRepository::STATUS_READY, $replacing, $candidate->logId);
            // The check of its calls may have built the catalogue of this
            // request: the drafts are drawn again with the version kept.
            $this->catalog->reset();
        } catch (InvalidSiteComponentException $exception) {
            $this->support->flash($request, 'danger', implode(' ', $exception->problems));

            return $screen;
        }

        $componentId = $this->components->idOf($component->code);

        if (null === $replacing) {
            $this->candidates->attach([$candidate->logId], $componentId);
        }

        if (null === $replacing) {
            $this->support->flash($request, 'success', $this->support->translate('"%label%" is a component of the site: pages may use it, and the generator is offered it.', ['%label%' => $component->label]));
        } else {
            [$rendered, $left] = $this->renderDraftsUsing($component->name());
            $this->support->flash($request, 'success', $this->support->translate(
                '"%label%" is changed: %rendered% draft(s) drawn again with it. Published pages change at their next publication.',
                ['%label%' => $component->label, '%rendered%' => $rendered],
            ));

            if ([] !== $left) {
                $this->support->flash($request, 'warning', $this->support->translate('Drafts left as they were, to save from their screen: %pages%', ['%pages%' => implode(', ', $left)]));
            }
        }

        return $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$component->code]);
    }

    /**
     * The page of a component of the site is the one of every component: this
     * address stays for the links already given out.
     */
    #[Route('/{component}', name: 'show', requirements: ['component' => self::CODE], methods: ['GET'])]
    public function show(string $component): Response
    {
        return new RedirectResponse($this->urls->generate('admin.cms.components.show', ['name' => 'Site:'.$component]), Response::HTTP_MOVED_PERMANENTLY);
    }

    /**
     * A prototype kept for the whole site: made from a page (by its editor
     * or by the generator writing it), it was in the catalogue for the pages
     * that hold it alone. From here on it is offered like any component.
     */
    #[Route('/{component}/promote', name: 'promote', requirements: ['component' => self::CODE], methods: ['POST'])]
    public function promote(string $component, Request $request): Response
    {
        $this->denyUnlessMayMake();

        $kept = $this->components->find($component) ?? throw new NotFoundHttpException();

        if (SiteComponentRepository::STATUS_DRAFT === $this->components->status($component)) {
            $this->components->promote($component);
            $this->support->flash($request, 'success', $this->support->translate('"%label%" is a component of the site: pages may use it, and the generator is offered it.', ['%label%' => $kept->label]));
        }

        return $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$component]);
    }

    /**
     * The props typed in the controls of the page of the component become its
     * example: what the toolkit, the preview and the generator are shown of it,
     * and what a section starts from when it is added. The status stays what it
     * was: a prototype stays a prototype. A component of the theme or of the
     * module has no example to rewrite here.
     */
    #[Route('/{component}/sample', name: 'sample', requirements: ['component' => self::CODE], methods: ['POST'])]
    public function sample(string $component, Request $request): Response
    {
        $this->denyUnlessMayMake();

        $kept = $this->components->find($component) ?? throw new NotFoundHttpException();
        $status = $this->components->status($component) ?? throw new NotFoundHttpException();
        $definition = $this->catalog->find($kept->name()) ?? throw new NotFoundHttpException();

        try {
            $sample = $this->typedProps->read($request, $definition);
            $changed = $this->validator->validate(new SiteComponent($kept->code, $kept->label, $kept->description, $kept->props, $sample, $kept->template, $kept->css, $kept->provenance));
            // The same version with another example: the call it came from stays marked.
            $this->components->save($changed, $status, $kept->code, $this->components->generationOf($kept->code));
        } catch (InvalidDocumentException|InvalidSiteComponentException $exception) {
            $problems = $exception instanceof InvalidDocumentException ? $exception->translated($this->translator) : $exception->problems;
            $this->support->flash($request, 'danger', implode(' ', $problems));

            return $this->support->redirect('admin.cms.components.show', ['name' => $kept->name()]);
        }

        $this->catalog->reset();
        $this->support->flash($request, 'success', $this->support->translate('The values typed are now the example of "%label%".', ['%label%' => $kept->label]));

        return $this->support->redirect('admin.cms.components.show', ['name' => $kept->name()]);
    }

    /**
     * A component copied under a new code, to vary from it: the same
     * template, stylesheet, props, example and mark of provenance, without a
     * call to the generator. The copy is a prototype, offered to nobody
     * until it is changed and kept, or kept for the whole site: the
     * generator is never offered two identical components.
     */
    #[Route('/{component}/copy', name: 'copy', requirements: ['component' => self::CODE], methods: ['POST'])]
    public function copy(string $component, Request $request): Response
    {
        $this->denyUnlessMayMake();

        $source = $this->components->find($component) ?? throw new NotFoundHttpException();
        $code = trim((string) $request->request->get('code', ''));
        $label = trim((string) $request->request->get('label', ''));

        try {
            $copy = $this->validator->validate(new SiteComponent($code, $label, $source->description, $source->props, $source->sample, $source->template, $source->css, $source->provenance));
            $this->components->save($copy, SiteComponentRepository::STATUS_DRAFT);
        } catch (InvalidSiteComponentException $exception) {
            $this->support->flash($request, 'danger', implode(' ', $exception->problems));

            return $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$source->code]);
        }

        $this->support->flash($request, 'success', $this->support->translate(
            '"%label%" is a copy of "%source%", kept as a prototype: ask it a change, then keep it for the whole site.',
            ['%label%' => $copy->label, '%source%' => $source->label],
        ));

        return $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$copy->code]);
    }

    /**
     * A variant of a component of the theme: a prototype that draws it with
     * the same props and the same example, without a call to the generator.
     * The name travels in the body: the one of the theme holds colons.
     */
    #[Route('/variant', name: 'variant', methods: ['POST'])]
    public function variant(Request $request): Response
    {
        $this->denyUnlessMayMake();

        $source = $this->catalog->find((string) $request->request->get('component', ''));

        if (!$source instanceof ThemeComponentSection) {
            throw new NotFoundHttpException();
        }

        $screen = $this->support->redirect('admin.cms.components.show', ['name' => $source->name()]);

        if (null !== $refusal = $this->variants->refusal($source)) {
            $this->support->flash($request, 'danger', $refusal->trans($this->translator));

            return $screen;
        }

        try {
            $variant = $this->validator->validate($this->variants->of($source, trim((string) $request->request->get('code', '')), trim((string) $request->request->get('label', ''))));
            $this->components->save($variant, SiteComponentRepository::STATUS_DRAFT);
        } catch (InvalidSiteComponentException $exception) {
            $this->support->flash($request, 'danger', implode(' ', $exception->problems));

            return $screen;
        }

        $this->support->flash($request, 'success', $this->support->translate(
            '"%label%" is a variant of "%source%", kept as a prototype: ask it a change, then keep it for the whole site.',
            ['%label%' => $variant->label, '%source%' => $source->label()],
        ));

        return $this->support->redirect('admin.cms.components.show', ['name' => $variant->name()]);
    }

    /**
     * Deleting a component no page holds. One a page holds, draft or online,
     * in any language, stays: the page would hold a section the catalogue no
     * longer knows. Its calls stay in the ledger, which is what the site spent.
     */
    #[Route('/{component}/delete', name: 'delete', requirements: ['component' => self::CODE], methods: ['POST'])]
    public function delete(string $component, Request $request): Response
    {
        $this->denyUnlessMayMake();

        $kept = $this->components->find($component) ?? throw new NotFoundHttpException();
        $pages = $this->usage->pageCounts()[$kept->name()] ?? 0;

        if ($pages > 0) {
            $this->support->flash($request, 'danger', $this->support->translate('"%label%" is used by %count% page(s): take it out of them before deleting it.', ['%label%' => $kept->label, '%count%' => $pages]));

            return $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$component]);
        }

        // A component that another draws would leave it drawing nothing there.
        if ([] !== $callers = $this->callers->of($component)) {
            $this->support->flash($request, 'danger', $this->support->translate('"%label%" is drawn by %components%: take it out of them before deleting it.', ['%label%' => $kept->label, '%components%' => implode(', ', array_map(static fn (SiteComponent $caller): string => $caller->label, $callers))]));

            return $this->support->redirect('admin.cms.components.show', ['name' => 'Site:'.$component]);
        }

        $this->components->delete($component);
        // A component switched off and deleted leaves no name behind in the
        // list of the ones put away.
        $this->availability->setOffered($kept->name(), true);
        $this->support->flash($request, 'success', $this->support->translate('"%label%" is deleted.', ['%label%' => $kept->label]));

        return $this->support->redirect('admin.cms.components.list');
    }

    /**
     * Draws again the drafts that hold the component, the way
     * `thelia_cms:render` does: a draft whose new rendering would lose custom
     * code its author may not write, or that fails, is left as it was and
     * named.
     *
     * @return array{0: int, 1: list<string>} the drafts drawn again, and the ones left
     */
    private function renderDraftsUsing(string $name): array
    {
        $rendered = 0;
        $left = [];

        foreach ($this->pagesUsing->drafts($name) as $draft) {
            try {
                $outcome = $this->writer->renderDraftAgain($draft['pageId'], $draft['locale']);
            } catch (\Throwable) {
                $outcome = null;
            }

            if (DraftRendering::Rendered === $outcome || DraftRendering::Unchanged === $outcome) {
                ++$rendered;
            } else {
                $left[] = \sprintf('#%d (%s)', $draft['pageId'], $draft['locale']);
            }
        }

        return [$rendered, $left];
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function render(string $template, array $parameters): Response
    {
        return new Response($this->twig->render(self::TEMPLATES.$template, $parameters + [
            'assets_version' => substr(hash('xxh3', $this->assets->version('assets/component-generator.js')), 0, 12),
        ]));
    }

    /**
     * The language the frame draws a candidate in: the one the screens are shown in, when it is a language of the site
     * (Thelia); a host whose requests carry a bare `en` draws it in the language being edited.
     */
    private function frameLocale(Request $request): string
    {
        return 1 === preg_match('/^[a-z]{2}_[A-Z]{2}$/', $request->getLocale()) ? $request->getLocale() : $this->languages->edited($request)->locale;
    }

    private function mayMake(): bool
    {
        return $this->permission->mayMake();
    }

    private function denyUnlessMayMake(): void
    {
        if (!$this->mayMake()) {
            throw new AccessDeniedHttpException($this->support->translate('Making a component takes the settings and the custom code permissions.'));
        }
    }
}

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

use OpenStudio\CmsBundle\Generation\Admin\PreviewWidths;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\FontStacks;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use OpenStudio\CmsBundle\Settings\SiteStyles;
use OpenStudio\CmsBundle\Settings\Style\StyleChoices;
use OpenStudio\CmsBundle\Settings\Style\ThemeSettings;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * The colours and the typography of the site, tried on a page of the site and published at once.
 *
 * A trial lives in the browser: the server knows what is online and the version before. A font is uploaded or deleted by
 * the script of the screen, which keeps the trial under way.
 */
#[Route('/admin/cms/styles', name: 'admin.cms.styles.')]
final readonly class SiteStylesScreenController
{
    public const string SCREEN_ROUTE = 'admin.cms.styles.show';

    private const string TEMPLATE = '@OpenStudioCms/backOffice/default-twig/styles/show.html.twig';

    public function __construct(
        private Environment $twig,
        private AdminControllerSupport $support,
        private SiteStylesScreen $screen,
        private SiteStyles $styles,
        private ThemeSettings $theme,
        private SiteFonts $fonts,
        private FontStacks $stacks,
        private PreviewWidths $widths,
        private Languages $languages,
        private CachePurger $httpCache,
        private ActivityLog $activityLog,
    ) {
    }

    #[Route('', name: 'show', methods: ['GET'])]
    public function show(Request $request): Response
    {
        return new Response($this->twig->render(self::TEMPLATE, [
            'settings' => $this->screen->settings(),
            'font_choices' => $this->screen->fontChoices(),
            'fonts_in_use' => $this->styles->fontFilesInUse(),
            'pages' => $this->screen->pages($this->languages->edited($request)->locale),
            'home' => $request->getBasePath().'/',
            'widths' => $this->widths->widths(),
            'may_publish' => $this->support->isGranted(CmsResources::STYLES, AccessLevel::Update),
            'has_previous' => null !== $this->styles->previousChoices(),
            'font_bytes' => self::fontBytes(),
        ]));
    }

    #[Route('/publish', name: 'publish', methods: ['POST'])]
    public function publish(Request $request): RedirectResponse
    {
        $this->denyUnlessUpdate();

        $values = json_decode($request->request->getString('values'), true);

        if (!\is_array($values)) {
            return $this->back($request, 'danger', 'Nothing was sent.');
        }

        $choices = StyleChoices::fromArray($values, $this->stacks)->limitedTo(array_keys($this->theme->all()));

        // All of it or nothing: half of a set of colours is not what was tried.
        if (\count($choices->values) !== \count($values) || [] !== array_filter($choices->fontFiles(), fn (string $file): bool => !$this->fonts->has($file))) {
            return $this->back($request, 'danger', 'Nothing was published: one of the settings holds a value this screen does not write. Reload the screen and try again.');
        }

        if (!$this->styles->publish($choices)) {
            return $this->back($request, 'info', 'These styles are online already.');
        }

        $this->changed('PUBLISH', \sprintf('Site styles published (%d changed from the theme)', \count($choices->values)));

        return $this->back($request, 'success', 'These styles are online.');
    }

    #[Route('/restore', name: 'restore', methods: ['POST'])]
    public function restore(Request $request): RedirectResponse
    {
        $this->denyUnlessUpdate();

        if (!$this->styles->restorePrevious()) {
            return $this->back($request, 'info', 'There is no version before this one.');
        }

        $this->changed('RESTORE', 'Site styles: the version before is online again');

        return $this->back($request, 'success', 'The version before is online again. The same button brings back the one it replaced.');
    }

    #[Route('/fonts', name: 'font_add', methods: ['POST'])]
    public function addFont(Request $request): JsonResponse
    {
        $this->denyUnlessUpdate();

        $file = $request->files->get('font');

        if (!$file instanceof UploadedFile) {
            return $this->refusal('Choose a font file.');
        }

        if (!$file->isValid() || $file->getSize() > self::fontBytes()) {
            return $this->refusal('This font is too large.');
        }

        try {
            $name = $this->fonts->store($file);
        } catch (\RuntimeException) {
            return $this->refusal('This file is not a WOFF2 font.');
        }

        $this->activityLog->record('CREATE', 0, \sprintf('Font "%s" uploaded', $name), CmsResources::STYLES);

        return new JsonResponse($this->screen->fontFile($name), Response::HTTP_CREATED);
    }

    #[Route('/fonts/delete', name: 'font_delete', methods: ['POST'])]
    public function deleteFont(Request $request): JsonResponse
    {
        $this->denyUnlessUpdate();

        $file = $request->request->getString('file');

        if (\in_array($file, $this->styles->fontFilesInUse(), true)) {
            return $this->refusal('The site writes with this font, or did in the version before this one.', Response::HTTP_CONFLICT);
        }

        if ($this->fonts->has($file)) {
            $this->fonts->delete($file);
            $this->activityLog->record('DELETE', 0, \sprintf('Font "%s" deleted', $file), CmsResources::STYLES);
        }

        return new JsonResponse(['file' => $file]);
    }

    private function changed(string $action, string $message): void
    {
        // The address of the stylesheet is on every page, so every cached page is stale.
        $this->httpCache->purge([CacheTags::SITE]);
        $this->activityLog->record($action, 0, $message, CmsResources::STYLES);
    }

    private static function fontBytes(): int
    {
        return (int) min(SiteFonts::MAXIMUM_BYTES, UploadedFile::getMaxFilesize());
    }

    private function refusal(string $message, int $status = Response::HTTP_UNPROCESSABLE_ENTITY): JsonResponse
    {
        return new JsonResponse(['message' => $this->support->translate($message)], $status);
    }

    private function back(Request $request, string $type, string $message): RedirectResponse
    {
        $this->support->flash($request, $type, $this->support->translate($message));

        return $this->support->redirect(self::SCREEN_ROUTE);
    }

    private function denyUnlessUpdate(): void
    {
        $this->support->denyUnless(CmsResources::STYLES, AccessLevel::Update, 'You are not allowed to publish the styles of the site.');
    }
}

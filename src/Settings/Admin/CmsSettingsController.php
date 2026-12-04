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

use OpenStudio\CmsBundle\Generation\GeneratorSettings;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicySettings;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * The settings of the site: what it is, what it answers when an address does not
 * exist, and whether it is open.
 */
#[Route('/admin/cms/settings', name: 'admin.cms.settings.')]
final readonly class CmsSettingsController
{
    private const string TEMPLATE = '@TheliaCMSModule/backOffice/default-twig/settings/edit.html.twig';

    public function __construct(
        private Environment $twig,
        private FormFactoryInterface $forms,
        private AdminControllerSupport $support,
        private CmsSettings $settings,
        private UrlGeneratorInterface $urls,
        private Languages $languages,
        private CmsSettingsWriter $writer,
        private GeneratorSettings $generator,
        private ContentSecurityPolicySettings $contentSecurityPolicy,
        private SiteModeHost $siteMode,
        private GeneratorSettingsHost $generatorHost,
    ) {
    }

    #[Route('', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request): Response
    {
        $lang = $this->languages->edited($request);
        $offersSiteMode = $this->siteMode->offersSiteMode();
        $hasGenerator = $this->generatorHost->hasGenerator();

        $data = [
            'notFoundPageId' => $this->settings->notFoundPageId(),
            'maintenanceActive' => $this->settings->isMaintenanceActive(),
            'maintenancePageId' => $this->settings->maintenancePageId(),
            'maintenanceAllowlist' => implode("\n", $this->settings->maintenanceAllowlist()),
            'trashRetentionDays' => $this->settings->trashRetentionDays(),
            'httpCacheTtl' => $this->settings->httpCacheTtl(),
            'cspMode' => $this->contentSecurityPolicy->mode()->value,
            'cspHosts' => implode("\n", $this->contentSecurityPolicy->hosts()),
        ];

        if ($offersSiteMode) {
            $data['siteMode'] = $this->settings->siteMode()->value;
        }

        if ($hasGenerator) {
            $data += [
                'generatorMaxTokens' => $this->generator->maxTokens(),
                'generatorWebFetch' => $this->generator->webFetch(),
                'generatorComponentMaking' => $this->generator->componentMaking(),
                'aiLabel' => $this->generator->showsAiLabel(),
                'textMaxTokens' => $this->generator->textMaxTokens(),
            ];
        }

        $form = $this->forms->create(CmsSettingsType::class, $data, [
            'page_source' => $this->pageSource($lang->locale),
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->denyUnlessUpdate();

            return $this->save($request, $form->getData());
        }

        return new Response($this->twig->render(self::TEMPLATE, [
            'form' => $form->createView(),
            'edit_locale' => $lang->locale,
            'may_update' => $this->support->isGranted(CmsResources::SETTINGS, AccessLevel::Update),
            'offers_site_mode' => $offersSiteMode,
            'is_showcase' => $this->settings->isShowcase(),
            'editor_profile_exists' => $offersSiteMode && $this->siteMode->editorProfileExists(),
            'client_ip' => $request->getClientIp(),
            'retry_after' => CmsSettings::RETRY_AFTER,
            'has_generator' => $hasGenerator,
            'ai_unavailable' => $hasGenerator ? $this->generatorHost->unavailableReasons() : [],
            'ai_settings_url' => $this->generatorHost->settingsAddress(),
        ]));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function save(Request $request, array $data): RedirectResponse
    {
        $notice = $this->writer->save($data);

        if (null !== $notice) {
            $this->flash($request, 'info', $notice);
        }

        $this->flash($request, 'success', 'Settings saved.');

        return $this->support->redirect('admin.cms.settings.edit');
    }

    /** The searched source of the pages; none on a host that has no such screen, and the page fields are plain numbers. */
    private function pageSource(string $locale): ?string
    {
        try {
            return $this->urls->generate('admin.cms.partials.sources.pages', ['locale' => $locale]);
        } catch (RouteNotFoundException) {
            return null;
        }
    }

    private function flash(Request $request, string $type, string $message): void
    {
        $this->support->flash($request, $type, $this->support->translate($message));
    }

    private function denyUnlessUpdate(): void
    {
        $this->support->denyUnless(CmsResources::SETTINGS, AccessLevel::Update, 'You are not allowed to change these settings.');
    }
}

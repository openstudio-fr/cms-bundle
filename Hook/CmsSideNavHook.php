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

namespace TheliaCMS\Hook;

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Thelia\Core\Event\Hook\HookRenderEvent;
use Thelia\Core\Hook\BaseHook;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Core\Template\Parser\ParserResolver;
use Twig\Environment;

/**
 * Adds the "CMS" section to the back-office sidebar.
 *
 * Dependencies are injected through the constructor: with #[Required] setters
 * the hook renders empty without ever reporting an error.
 */
class CmsSideNavHook extends BaseHook
{
    /** Where every screen of this module answers. */
    private const string SECTION_PATH = '/admin/cms';

    /**
     * The folder and content screens of the shop, linked from this section
     * since it replaces the folder section of the theme.
     *
     * @var list<string>
     */
    private const array FOLDER_PATHS = ['/admin/folder', '/admin/content'];

    public function __construct(
        private readonly AdministratorAccess $access,
        private readonly UrlGeneratorInterface $urls,
        private readonly Environment $twig,
        private readonly CmsSettings $settings,
        // Read on every rendering: BaseHook keeps the first request it is given.
        private readonly RequestStack $requests,
        ?EventDispatcherInterface $dispatcher = null,
        ?ParserResolver $parserResolver = null,
    ) {
        parent::__construct($dispatcher, $parserResolver);
    }

    public static function getSubscribedHooks(): array
    {
        return [
            'main.in-top-menu-items' => [
                ['type' => 'back', 'method' => 'onMainInTopMenuItems'],
            ],
        ];
    }

    public function onMainInTopMenuItems(HookRenderEvent $event): void
    {
        $maySeePages = $this->access->isGranted(CmsResources::PAGE, AccessLevel::View);

        // The folders used to have a section of their own: a profile allowed on
        // them and on nothing of the CMS still finds them here.
        if (!$maySeePages && !$this->access->isGranted(AdminResources::FOLDER, AccessLevel::View)) {
            return;
        }

        // Each entry is offered only to a profile allowed to open it: a link
        // leading straight to a 403 is worse than no link.
        $maySeeMenus = $this->access->isGranted(CmsResources::MENU, AccessLevel::View);
        $maySeeForms = $this->access->isGranted(CmsResources::FORM, AccessLevel::View);
        $maySeeMedia = $this->access->isGranted(CmsResources::MEDIA, AccessLevel::View);
        $maySeeSettings = $this->access->isGranted(CmsResources::SETTINGS, AccessLevel::View);

        // Rendered through the Twig environment rather than BaseHook::render():
        // the parser only knows the module template directories registered for
        // the *active* template, so a namespaced name is the reliable form.
        // The scripts and site styles screens are not offered: they are closed
        // by CmsAdminGuard, which says why.
        $event->add($this->twig->render('@TheliaCMSModule/backOffice/default-twig/side-nav.html.twig', [
            'pages_url' => $maySeePages ? $this->urls->generate('admin.cms.pages.list') : null,
            'tags_url' => $maySeePages ? $this->urls->generate('admin.cms.tags.list') : null,
            'zone_url' => $maySeePages ? $this->urls->generate('admin.cms.zones.header') : null,
            // The templates of pages are the page types, a screen of the
            // settings: reached from here too, where the pages are.
            'page_templates_url' => $maySeeSettings ? $this->urls->generate('admin.cms.settings.page_types.list') : null,
            'menus_url' => $maySeeMenus ? $this->urls->generate('admin.cms.menus.list') : null,
            'forms_url' => $maySeeForms ? $this->urls->generate('admin.cms.forms.list') : null,
            'media_url' => $maySeeMedia ? $this->urls->generate('admin.cms.media.list') : null,
            // The components and the skills steer the generator: whoever may
            // see the settings may read them.
            'components_url' => $maySeeSettings ? $this->urls->generate('admin.cms.components.list') : null,
            'skills_url' => $maySeeSettings ? $this->urls->generate('admin.cms.skills.list') : null,
            'settings_url' => $maySeeSettings ? $this->urls->generate('admin.cms.settings.edit') : null,
            // Written for whoever edits the pages, who is who reads it.
            'documentation_url' => $maySeePages ? $this->urls->generate('admin.cms.documentation') : null,
            'is_active' => $this->isOnACmsScreen(),
            // On a showcase site the content *is* the site, so its section comes
            // before the shop ones. The sidebar is a flex column, so ordering it
            // is a matter of one property rather than of a theme override.
            'is_first' => $this->settings->isShowcase(),
            'section_label' => $this->trans('CMS', [], TranslationDomain::NAME),
            'pages_label' => $this->trans('Pages', [], TranslationDomain::NAME),
            'tags_label' => $this->trans('Tags', [], TranslationDomain::NAME),
            'zone_label' => $this->trans('Header zone', [], TranslationDomain::NAME),
            'page_templates_label' => $this->trans('Page templates', [], TranslationDomain::NAME),
            'menus_label' => $this->trans('Menus', [], TranslationDomain::NAME),
            'folders_label' => $this->trans('Folders', [], TranslationDomain::NAME),
            'forms_label' => $this->trans('Forms', [], TranslationDomain::NAME),
            'media_label' => $this->trans('Media', [], TranslationDomain::NAME),
            'components_label' => $this->trans('Components', [], TranslationDomain::NAME),
            'skills_label' => $this->trans('Skills', [], TranslationDomain::NAME),
            'settings_label' => $this->trans('Settings', [], TranslationDomain::NAME),
            'documentation_label' => $this->trans('Documentation', [], TranslationDomain::NAME),
        ]));
    }

    /**
     * Whether the screen on display is one of this module.
     *
     * The path is read up to the segment boundary: another module answering on
     * `/admin/cms-import` is not a screen of this one, and would otherwise light
     * up its section of the sidebar.
     */
    private function isOnACmsScreen(): bool
    {
        $path = (string) $this->requests->getMainRequest()?->getPathInfo();

        if (self::SECTION_PATH === $path || str_starts_with($path, self::SECTION_PATH.'/')) {
            return true;
        }

        // Matched the way the theme matches its own folder section, as a prefix:
        // the folder screens answer on `/admin/folders` and `/admin/folder/...`.
        foreach (self::FOLDER_PATHS as $folderPath) {
            if (str_starts_with($path, $folderPath)) {
                return true;
            }
        }

        return false;
    }
}

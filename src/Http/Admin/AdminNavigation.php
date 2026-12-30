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

namespace OpenStudio\CmsBundle\Http\Admin;

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The entries of the CMS section of the navigation, for the administrator who is signed in: in their order, each
 * only for a profile allowed to open it (a link leading straight to a 403 is worse than no link), and only where the
 * route exists on the host (a screen that has not reached a host is not offered there).
 */
final readonly class AdminNavigation
{
    /** Where every screen of the module answers. */
    public const string SECTION_PATH = '/admin/cms';

    /**
     * Key, right, route, label (English, translated in the domain of the module), test id.
     *
     * @var list<array{string, string, string, string, string|null}>
     */
    private const array ENTRIES = [
        ['pages', CmsResources::PAGE, 'admin.cms.pages.list', 'Pages', null],
        // The templates of pages are the page types, a screen of the settings: reached from here too, where the pages are.
        ['page-templates', CmsResources::SETTINGS, 'admin.cms.settings.page_types.list', 'Page templates', 'bo-nav-cms-page-templates'],
        ['tags', CmsResources::PAGE, 'admin.cms.tags.list', 'Tags', 'bo-nav-cms-tags'],
        ['header-zone', CmsResources::PAGE, 'admin.cms.zones.header', 'Header zone', 'bo-nav-cms-header-zone'],
        ['menus', CmsResources::MENU, 'admin.cms.menus.list', 'Menus', null],
        ['forms', CmsResources::FORM, 'admin.cms.forms.list', 'Forms', null],
        ['media', CmsResources::MEDIA, 'admin.cms.media.list', 'Media', null],
        // The components and the skills steer the generator: whoever may see the settings may read them.
        ['components', CmsResources::SETTINGS, 'admin.cms.components.list', 'Components', 'bo-nav-cms-components'],
        ['skills', CmsResources::SETTINGS, 'admin.cms.skills.list', 'Skills', 'bo-nav-cms-skills'],
        ['styles', CmsResources::STYLES, 'admin.cms.styles.show', 'Site styles', 'bo-nav-cms-styles'],
        ['transfer', CmsResources::TRANSFER, 'admin.cms.transfer.show', 'Import / export', 'bo-nav-cms-transfer'],
        ['settings', CmsResources::SETTINGS, 'admin.cms.settings.edit', 'Settings', null],
        // Written for whoever edits the pages, who is who reads it.
        ['documentation', CmsResources::PAGE, 'admin.cms.documentation', 'Documentation', 'bo-nav-cms-documentation'],
    ];

    public function __construct(
        private AdministratorAccess $access,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private RequestStack $requests,
    ) {
    }

    /**
     * @return list<NavigationEntry>
     */
    public function entries(): array
    {
        $path = $this->path();
        $entries = [];
        $bases = [];

        foreach (self::ENTRIES as [$key, $right, $route, $label, $testId]) {
            if (!$this->access->isGranted($right, AccessLevel::View)) {
                continue;
            }

            try {
                $url = $this->urls->generate($route);
            } catch (RouteNotFoundException) {
                continue;
            }

            $entries[] = new NavigationEntry($key, $this->translator->trans($label, [], TranslationDomain::NAME), $url, $route, $testId, self::isUnder($path, (string) parse_url($url, \PHP_URL_PATH)));
            $bases[$key] = (string) parse_url($url, \PHP_URL_PATH);
        }

        // A screen under another one (page templates, under the settings) lights its own entry only: the longest address.
        $deepest = '';

        foreach ($entries as $entry) {
            if ($entry->active && \strlen($bases[$entry->key]) > \strlen($deepest)) {
                $deepest = $bases[$entry->key];
            }
        }

        return array_map(
            static fn (NavigationEntry $entry): NavigationEntry => $entry->active && $bases[$entry->key] !== $deepest
                ? new NavigationEntry($entry->key, $entry->label, $entry->url, $entry->route, $entry->testId, false)
                : $entry,
            $entries,
        );
    }

    /**
     * Whether the screen on display is one of this module, read up to the segment boundary: another module answering
     * on `/admin/cms-import` is not a screen of this one.
     */
    public function onASection(): bool
    {
        return self::isUnder($this->path(), self::SECTION_PATH);
    }

    private function path(): string
    {
        return (string) $this->requests->getMainRequest()?->getPathInfo();
    }

    private static function isUnder(string $path, string $base): bool
    {
        return '' !== $base && ($path === $base || str_starts_with($path, rtrim($base, '/').'/'));
    }
}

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

namespace OpenStudio\CmsBundle\Tests\Unit\Http;

use OpenStudio\CmsBundle\Http\Admin\AdminNavigation;
use OpenStudio\CmsBundle\Http\Admin\NavigationEntry;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Tests\Support\InMemoryAdministratorAccess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The entries of the CMS section of the navigation: in their order, by right, only where the route exists, with the
 * screen on display marked.
 */
final class AdminNavigationTest extends TestCase
{
    private const array ROUTES = [
        'admin.cms.pages.list' => '/admin/cms/pages',
        'admin.cms.settings.page_types.list' => '/admin/cms/settings/page-types',
        'admin.cms.tags.list' => '/admin/cms/tags',
        'admin.cms.zones.header' => '/admin/cms/zones/header',
        'admin.cms.menus.list' => '/admin/cms/menus',
        'admin.cms.forms.list' => '/admin/cms/forms',
        'admin.cms.media.list' => '/admin/cms/media',
        'admin.cms.components.list' => '/admin/cms/components',
        'admin.cms.skills.list' => '/admin/cms/skills',
        'admin.cms.styles.show' => '/admin/cms/styles',
        'admin.cms.transfer.show' => '/admin/cms/transfer',
        'admin.cms.settings.edit' => '/admin/cms/settings',
        'admin.cms.documentation' => '/admin/cms/documentation',
    ];

    public function testAnAdministratorWhoMayDoEverythingSeesTheEntriesInTheirOrderWithTheirTestIds(): void
    {
        $entries = self::navigation(self::everything())->entries();

        self::assertSame(['pages', 'page-templates', 'tags', 'header-zone', 'menus', 'forms', 'media', 'components', 'skills', 'styles', 'transfer', 'settings', 'documentation'], array_map(static fn (NavigationEntry $entry): string => $entry->key, $entries));
        self::assertSame(['Pages', 'Page templates', 'Tags', 'Header zone', 'Menus', 'Forms', 'Media', 'Components', 'Skills', 'Site styles', 'Import / export', 'Settings', 'Documentation'], array_map(static fn (NavigationEntry $entry): string => $entry->label, $entries));
        self::assertSame([null, 'bo-nav-cms-page-templates', 'bo-nav-cms-tags', 'bo-nav-cms-header-zone', null, null, null, 'bo-nav-cms-components', 'bo-nav-cms-skills', 'bo-nav-cms-styles', 'bo-nav-cms-transfer', null, 'bo-nav-cms-documentation'], array_map(static fn (NavigationEntry $entry): ?string => $entry->testId, $entries));
        self::assertSame('/admin/cms/tags', $entries[2]->url);
        self::assertSame(array_keys(self::ROUTES), array_map(static fn (NavigationEntry $entry): string => $entry->route, $entries), 'The route of each entry, in the order of the entries.');
    }

    public function testAnEntryThatIsNoLongerActiveKeepsItsRoute(): void
    {
        $entries = self::navigation(self::everything(), self::ROUTES, '/admin/cms/settings/page-types')->entries();
        $settings = array_values(array_filter($entries, static fn (NavigationEntry $entry): bool => 'settings' === $entry->key));

        self::assertFalse($settings[0]->active);
        self::assertSame('admin.cms.settings.edit', $settings[0]->route);
    }

    public function testAnEntryIsOfferedOnlyToAProfileAllowedToOpenIt(): void
    {
        $entries = self::navigation([CmsResources::PAGE => [AccessLevel::View], CmsResources::MENU => [AccessLevel::View]])->entries();

        self::assertSame(['pages', 'tags', 'header-zone', 'menus', 'documentation'], array_map(static fn (NavigationEntry $entry): string => $entry->key, $entries), 'No forms, no media, nothing of the settings.');
    }

    public function testNothingIsOfferedWithoutAnyRight(): void
    {
        self::assertSame([], self::navigation([])->entries());
    }

    public function testAnEntryWhoseRouteIsNotOnTheHostIsLeftOut(): void
    {
        $entries = self::navigation(self::everything(), ['admin.cms.tags.list' => '/admin/cms/tags'])->entries();

        self::assertSame(['tags'], array_map(static fn (NavigationEntry $entry): string => $entry->key, $entries));
    }

    public function testTheScreenOnDisplayIsMarkedActiveAtTheSegmentBoundary(): void
    {
        $on = static fn (string $path): array => array_map(
            static fn (NavigationEntry $entry): bool => $entry->active,
            array_values(array_filter(self::navigation(self::everything(), self::ROUTES, $path)->entries(), static fn (NavigationEntry $entry): bool => 'tags' === $entry->key)),
        );

        self::assertSame([true], $on('/admin/cms/tags'));
        self::assertSame([true], $on('/admin/cms/tags/12'));
        self::assertSame([false], $on('/admin/cms/tagsmith'));
        self::assertSame([false], $on('/admin/cms/pages'));
        self::assertSame([false], $on('/admin/other'));
    }

    public function testAScreenUnderAnotherLightsItsOwnEntryOnly(): void
    {
        $active = static fn (string $path): array => array_map(
            static fn (NavigationEntry $entry): string => $entry->key,
            array_values(array_filter(self::navigation(self::everything(), self::ROUTES, $path)->entries(), static fn (NavigationEntry $entry): bool => $entry->active)),
        );

        self::assertSame(['page-templates'], $active('/admin/cms/settings/page-types'));
        self::assertSame(['page-templates'], $active('/admin/cms/settings/page-types/recipe/fields/new'));
        self::assertSame(['settings'], $active('/admin/cms/settings'), 'The settings screen itself lights the settings.');
    }

    public function testTheSectionIsOnDisplayOnTheRootOfTheModuleAndBelowIt(): void
    {
        $section = static fn (string $path): bool => self::navigation([], self::ROUTES, $path)->onASection();

        self::assertTrue($section('/admin/cms'));
        self::assertTrue($section('/admin/cms/anything/below'));
        self::assertFalse($section('/admin/cms-import'), 'Another module answering next to this one does not light up its section.');
        self::assertFalse($section('/admin'));
    }

    /**
     * @param array<string, list<AccessLevel>> $grants
     * @param array<string, string>            $routes
     */
    private static function navigation(array $grants, array $routes = self::ROUTES, string $path = '/admin/cms/pages'): AdminNavigation
    {
        $requests = new RequestStack();
        $requests->push(Request::create($path));

        $urls = new class($routes) implements UrlGeneratorInterface {
            private RequestContext $context;

            /**
             * @param array<string, string> $routes
             */
            public function __construct(private readonly array $routes)
            {
                $this->context = new RequestContext();
            }

            public function setContext(RequestContext $context): void
            {
                $this->context = $context;
            }

            public function getContext(): RequestContext
            {
                return $this->context;
            }

            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return $this->routes[$name] ?? throw new RouteNotFoundException($name);
            }
        };

        $translator = new class implements TranslatorInterface {
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $id;
            }

            public function getLocale(): string
            {
                return 'en_US';
            }
        };

        return new AdminNavigation(new InMemoryAdministratorAccess(1, $grants), $urls, $translator, $requests);
    }

    /**
     * @return array<string, list<AccessLevel>>
     */
    private static function everything(): array
    {
        $grants = [];

        foreach (CmsResources::all() as $right) {
            $grants[$right] = AccessLevel::cases();
        }

        return $grants;
    }
}

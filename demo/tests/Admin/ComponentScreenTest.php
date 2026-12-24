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

namespace App\Tests\Admin;

use OpenStudio\CmsBundle\Content\SectionAvailability;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Preview\ComponentPreviewLink;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Symfony\Content\DbalComponentRows;
use OpenStudio\CmsBundle\Symfony\Generation\DbalGenerationLedger;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Settings\DbalSettingStore;
use OpenStudio\CmsBundle\Tests\Contract\Admin\ComponentScreenContract;
use OpenStudio\CmsBundle\Tests\Contract\Admin\ThemeComponentVariantContract;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The screens of the components on a Symfony application, in the minimal layout of the bundle: the contract of the
 * screens, and what is this host's own: the sign-in, who may open them, the navigation, the modal of the form that adds
 * a component to a page (driven by the script of the bundle, which only this layout loads) and no form, no link and no
 * notice of the generator, whose routes only the Thelia adapter serves until step 7.
 */
final class ComponentScreenTest extends WebTestCase
{
    use ComponentScreenContract;
    use ScreenHost;
    use ThemeComponentVariantContract;

    /** What the generator draws on a screen of the components, in any state of the host. */
    private const string GENERATOR = '//form[contains(@action, "/site/generate")] | //*[@data-testid="cms-components-new"] | //*[@data-testid="cms-site-component-change"] | //*[@data-testid="cms-site-component-request"] | //*[@data-testid="cms-site-component-unavailable"] | //*[@data-testid="cms-site-component-not-allowed"]';

    protected function setUp(): void
    {
        $this->startScreenHost();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        unset($_SERVER['DEMO_GENERATOR_AVAILABLE'], $_ENV['DEMO_GENERATOR_AVAILABLE'], $_SERVER['DEMO_THEME_COMPONENTS'], $_ENV['DEMO_THEME_COMPONENTS']);
        putenv('DEMO_GENERATOR_AVAILABLE');
        putenv('DEMO_THEME_COMPONENTS');

        parent::tearDown();
    }

    public function testNoScreenOfTheComponentsDrawsAFormALinkOrANoticeOfTheGenerator(): void
    {
        $this->assertNoGeneratorOnEveryScreen();
    }

    /**
     * The step between the availability port and the routes of the generator: a host that says the generator is
     * available (what a screen asks to offer its buttons) and serves none of its routes. The template guards alone keep
     * the screens free of it.
     */
    public function testNoScreenDrawsTheGeneratorWhereItIsAvailableButItsRoutesAreNotServed(): void
    {
        self::ensureKernelShutdown();
        $_SERVER['DEMO_GENERATOR_AVAILABLE'] = $_ENV['DEMO_GENERATOR_AVAILABLE'] = '1';
        putenv('DEMO_GENERATOR_AVAILABLE=1');
        $this->startScreenHost();
        $this->clean();

        $this->assertNoGeneratorOnEveryScreen();
    }

    public function testTheRoutesOfTheGeneratorAreNotServedByThisHost(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        try {
            $router->generate('admin.cms.components.site.generate');
            self::fail('The route of the generator is served.');
        } catch (RouteNotFoundException) {
            $this->addToAssertionCount(1);
        }

        $token = $this->scriptToken($this->openScreen(self::COMPONENTS));

        self::assertSame(404, $this->sendRequest('POST', self::SITE.'/generate', ['_token' => $token, 'request' => 'A table of prices.']));
    }

    public function testTheComponentsAreInTheNavigationBetweenTheMediaAndTheSkills(): void
    {
        $links = $this->openScreen(self::COMPONENTS)->filterXPath('//*[@data-testid="bo-nav-cms"]//a');
        $paths = $links->each(static fn (Crawler $link): string => (string) parse_url((string) $link->attr('href'), \PHP_URL_PATH));

        $media = array_search('/admin/cms/media', $paths, true);
        $components = array_search('/admin/cms/components', $paths, true);
        $skills = array_search('/admin/cms/skills', $paths, true);

        self::assertNotFalse($media);
        self::assertNotFalse($components);
        self::assertNotFalse($skills);
        self::assertSame($media + 1, $components, 'The components come right after the media.');
        self::assertSame($components + 1, $skills, 'And right before the skills.');
        self::assertSame(\count($paths), \count(array_unique($paths)), 'No entry twice.');
    }

    public function testTheScriptOfTheBundleDrivesTheModalOfTheFormThatAddsToAPage(): void
    {
        foreach ([self::COMPONENTS, self::COMPONENTS.'/cms:richtext'] as $url) {
            self::assertSame(1, $this->openScreen($url)->filterXPath('//script[contains(@src, "cms-admin.js")]')->count(), $url.' loads the script of the bundle.');
        }

        $screen = $this->lastScreen();
        $this->client->request('GET', (string) $this->openScreen(self::COMPONENTS.'/cms:richtext')->filterXPath('//script[contains(@src, "cms-admin.js")]')->attr('src'));
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), 'The script is served.');
        self::assertSame(1, $this->openScreen(self::COMPONENTS.'/cms:richtext')->filterXPath('//*[@id="cms-component-add-dialog"][contains(@class, "modal")]')->count());
        self::assertSame(1, $this->lastScreen()->filterXPath('//*[@data-bs-toggle="modal"][@data-bs-target="#cms-component-add-dialog"]')->count(), 'The button opens it.');
        self::assertNotNull($screen);
    }

    public function testAnAnonymousVisitorIsSentToTheSignIn(): void
    {
        $this->browseAsAnonymous();

        $this->client->request('GET', self::COMPONENTS, [], [], ['HTTP_ACCEPT' => 'text/html']);

        self::assertResponseRedirects('/login?_target_path=/admin/cms/components');
    }

    public function testAnAccountOfTheHostThatIsNoAdministratorOfTheCmsIsRefused(): void
    {
        $this->client->loginUser(new InMemoryUser('customer', 'customer', ['ROLE_USER']), 'main');

        foreach ([self::COMPONENTS, self::COMPONENTS.'/cms:richtext'] as $url) {
            $this->client->request('GET', $url);

            self::assertResponseStatusCodeSame(403, $url);
        }
    }

    public function testTheLanguageOfTheScreenIsTheEditedOneWhereTheRequestCarriesABareCode(): void
    {
        // The request of a Symfony host carries `en` (its framework locale): the pickers and the select name a locale of the site all the same.
        self::assertSame('en', self::getContainer()->getParameter('kernel.default_locale'));

        $screen = $this->openScreen(self::COMPONENTS.'/cms:richtext');

        self::assertSame('fr_FR', $this->frameLocale($screen), 'The language being edited.');
        self::assertSame('fr_FR', $screen->filterXPath('//*[@data-testid="cms-component-language"]/option[@selected]')->attr('value'));
    }

    protected function signInWithRights(array $rights): void
    {
        $key = implode(',', array_map(static fn (string $resource, array $levels): string => $resource.':'.implode('+', array_map(static fn (AccessLevel $level): string => $level->value, $levels)), array_keys($rights), $rights));
        // The users of the kernel of the demonstration: the access of the provider is what a request reads.
        [$name, $roles] = [
            CmsResources::SETTINGS.':view' => ['viewer-settings', ['ROLE_CMS_SETTINGS_VIEW']],
            CmsResources::SETTINGS.':view+update' => ['editor-settings', ['ROLE_CMS_SETTINGS_VIEW', 'ROLE_CMS_SETTINGS_UPDATE']],
            CmsResources::SETTINGS.':view,'.CmsResources::PAGE.':view' => ['viewer-settings-pages', ['ROLE_CMS_SETTINGS_VIEW', 'ROLE_CMS_PAGE_VIEW']],
        ][$key] ?? throw new \LogicException('No user of the demonstration holds only '.$key.'.');

        $this->client->loginUser(new InMemoryUser($name, str_starts_with($name, 'editor') ? 'editor' : 'viewer', $roles), 'main');
    }

    protected function aThemeComponent(): string
    {
        $this->startWithAThemeThatOpensComponents();

        return 'Molecules:Stars:Base';
    }

    protected function aThemeComponentWithoutVariant(): array
    {
        $this->startWithAThemeThatOpensComponents();

        return ['Layouts:Trail:Base', 'links'];
    }

    private function startWithAThemeThatOpensComponents(): void
    {
        self::ensureKernelShutdown();
        $_SERVER['DEMO_THEME_COMPONENTS'] = $_ENV['DEMO_THEME_COMPONENTS'] = '1';
        putenv('DEMO_THEME_COMPONENTS=1');
        $this->startScreenHost();
        $this->clean();
    }

    protected function browseAsAnonymous(): void
    {
        $this->client->getCookieJar()->clear();
    }

    protected function pageWriter(): CmsPageWriter
    {
        return $this->testService(CmsPageWriter::class);
    }

    protected function adminPages(): CmsPageAdminRepository
    {
        return $this->testService(CmsPageAdminRepository::class);
    }

    protected function siteComponents(): SiteComponentRepository
    {
        return $this->testService(SiteComponentRepository::class);
    }

    protected function sectionCatalog(): SectionCatalog
    {
        return $this->testService(SectionCatalog::class);
    }

    protected function sectionAvailability(): SectionAvailability
    {
        return $this->testService(SectionAvailability::class);
    }

    protected function componentPreviewLink(): ComponentPreviewLink
    {
        return $this->testService(ComponentPreviewLink::class);
    }

    protected function generationLedger(): GenerationLedger
    {
        return $this->testService(GenerationLedger::class);
    }

    protected function aLocaleSwitchedOff(): string
    {
        // `de_DE` is declared by this host and not active.
        return 'de_DE';
    }

    protected function bumpDraftVersion(int $pageId, string $locale): void
    {
        $this->connection()->executeStatement('UPDATE '.DbalPageContentRows::TABLE.' SET draft_version = draft_version + 1 WHERE page_id = ? AND locale = ?', [$pageId, $locale]);
    }

    protected function giveTheCandidateTheId(int $candidate, int $id): void
    {
        $this->connection()->executeStatement('DELETE FROM cms_page_generation WHERE id = ? AND id <> ?', [$id, $candidate]);
        $this->connection()->executeStatement('UPDATE cms_page_generation SET id = ? WHERE id = ?', [$id, $candidate]);
    }

    protected function publishedHtml(int $pageId, string $locale): ?string
    {
        $html = $this->connection()->fetchOne('SELECT published_html FROM '.DbalPageContentRows::TABLE.' WHERE page_id = ? AND locale = ?', [$pageId, $locale]);

        return \is_string($html) ? $html : null;
    }

    protected function locale(): string
    {
        return 'fr_FR';
    }

    private function assertNoGeneratorOnEveryScreen(): void
    {
        $this->siteComponents()->save(PriceTable::component(), SiteComponentRepository::STATUS_READY);
        $this->sectionCatalog()->reset();
        $candidate = $this->givenACandidate(PriceTable::component());
        // A call that wrote no component offers to ask again where a component is made.
        $nothingMade = $this->givenACandidateThatIsAlreadyThere('PriceTable');

        foreach ([self::COMPONENTS, self::COMPONENTS.'/cms:richtext', self::COMPONENTS.'/Site:PriceTable', self::SITE.'/new', self::SITE.'/candidates/'.$candidate, self::SITE.'/candidates/'.$nothingMade] as $url) {
            $screen = $this->openScreen($url);

            self::assertSame(0, $screen->filterXPath(self::GENERATOR)->count(), $url.' draws something of the generator.');
            self::assertStringNotContainsString('AI settings of Thelia', $this->lastBody(), $url);
            self::assertStringNotContainsString('Asking the generator for a component takes', $this->lastBody(), $url);
        }

        self::assertSame(1, $this->openScreen(self::SITE.'/candidates/'.$candidate)->filterXPath('//form[@data-testid="cms-site-component-keep"]')->count(), 'Keeping a candidate stays.');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function testService(string $class): object
    {
        $service = self::getContainer()->get('test.'.$class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function clean(): void
    {
        foreach (['cms_content_step', 'cms_page_revision', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', DbalComponentRows::TABLE, DbalGenerationLedger::TABLE, DbalSettingStore::TABLE] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}

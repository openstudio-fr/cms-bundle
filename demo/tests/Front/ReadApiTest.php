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

namespace App\Tests\Front;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

/**
 * The read API through the whole HTTP cycle of a Symfony application, over the tables of the bundle: a page by the
 * path a visitor asks for, a menu. The site is French, then English.
 */
final class ReadApiTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    public function testAPageIsGivenAsJsonWithTheKeysOfThePayloadAndNeverIndexed(): void
    {
        $page = $this->aPage('Atelier', 'Workshop');

        $payload = $this->get('/api/cms/page?path=/p'.$page.'-fr');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame('application/json', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertSame('noindex', $this->client->getResponse()->headers->get('X-Robots-Tag'));
        self::assertNull($this->client->getResponse()->headers->get('Location'));
        self::assertSame(['status', 'locale', 'page', 'html', 'stylesheets', 'head', 'alternates', 'standIn'], array_keys($payload));
        self::assertSame(['id', 'type', 'title', 'chapo', 'titleBand', 'fields', 'documents', 'provenance', 'aiLabel'], array_keys($payload['page']));
        self::assertSame(200, $payload['status']);
        self::assertSame('fr_FR', $payload['locale']);
        self::assertSame($page, $payload['page']['id']);
        self::assertSame('Atelier', $payload['page']['title']);
        self::assertSame('<p>Corps Atelier</p>', $payload['html']);
        self::assertSame($payload['page']['title'], $payload['head']['title']);
        self::assertSame(['fr_FR', 'en_US'], array_column($payload['alternates'], 'locale'));
        self::assertFalse($payload['standIn']);

        $english = $this->get('/api/cms/page?path=/p'.$page.'-en');
        self::assertSame('en_US', $english['locale']);
        self::assertSame('Workshop', $english['page']['title']);
        self::assertSame([false, true], array_column($english['alternates'], 'current'));
    }

    public function testThePathOfAnEncodedAddressIsReadAsTheSiteReadsIt(): void
    {
        $page = $this->aPage('Café', 'Coffee', 'caf-é');

        $payload = $this->get('/api/cms/page?path='.rawurlencode('/caf-é'));

        self::assertSame($page, $payload['page']['id']);
        self::assertStringContainsString('"title":"Café"', (string) $this->client->getResponse()->getContent(), 'Accents are written as they are.');
    }

    public function testTheRootIsTheHomePageInTheLanguageTheRootServes(): void
    {
        $home = $this->aPage('Accueil', 'Welcome');
        $this->settings()->set(CmsSettings::HOME_PAGE, (string) $home);

        $root = $this->get('/api/cms/page?path=/');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame($home, $root['page']['id']);
        self::assertSame('fr_FR', $root['locale']);

        // The home page of the language the root does not serve answers on its own address, in that language.
        $english = $this->get('/api/cms/page?path=/p'.$home.'-en');
        self::assertSame(200, $english['status']);
        self::assertSame('en_US', $english['locale']);
        self::assertSame('Welcome', $english['page']['title']);
    }

    public function testTheHomeSlugOfTheRootLanguageIsARedirectInTheBodyNotInTheHeaders(): void
    {
        $home = $this->aPage('Accueil', 'Welcome');
        $this->settings()->set(CmsSettings::HOME_PAGE, (string) $home);

        $payload = $this->get('/api/cms/page?path=/p'.$home.'-fr');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertNull($this->client->getResponse()->headers->get('Location'));
        self::assertSame(['status' => 301, 'location' => 'http://localhost/'], $payload);
        self::assertSame('noindex', $this->client->getResponse()->headers->get('X-Robots-Tag'));
    }

    public function testAFormerAddressAndATrailingSlashAreRedirectsInTheBody(): void
    {
        $page = $this->aPage('Atelier', 'Workshop');
        $former = 'p'.$page.'-fr';
        $this->address()->write($page, 'fr_FR', 'nouvelle-adresse-'.$page);

        $payload = $this->get('/api/cms/page?path=/'.$former);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertNull($this->client->getResponse()->headers->get('Location'));
        self::assertSame(['status' => 301, 'location' => 'http://localhost/nouvelle-adresse-'.$page], $payload);
        self::assertStringContainsString('"location":"http://localhost/nouvelle', (string) $this->client->getResponse()->getContent(), 'Slashes are written as they are.');
        self::assertStringContainsString('cms-page-'.$page, (string) $this->client->getResponse()->headers->get('Cache-Tag'), 'A redirect is dropped with its page.');

        $slash = $this->get('/api/cms/page?path=/p'.$page.'-en/');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertNull($this->client->getResponse()->headers->get('Location'));
        self::assertSame(['status' => 301, 'location' => 'http://localhost/p'.$page.'-en'], $slash);
    }

    public function testAPageNotLiveIsNotFoundAndHasNoPayloadWithoutAStandIn(): void
    {
        $draft = $this->aPage('Brouillon', 'Draft', published: []);
        $frenchOnly = $this->aPage('Seule', 'Only', published: ['fr_FR']);

        self::assertSame(['status' => 404], $this->get('/api/cms/page?path=/p'.$draft.'-fr'));
        self::assertSame(404, $this->client->getResponse()->getStatusCode());
        self::assertNull($this->client->getResponse()->headers->get('Cache-Tag'), 'A 404 is filed under no page.');
        self::assertSame('noindex', $this->client->getResponse()->headers->get('X-Robots-Tag'));
        self::assertSame(['status' => 404], $this->get('/api/cms/page?path=/p'.$frenchOnly.'-en'));
        self::assertSame(['status' => 404], $this->get('/api/cms/page?path=/nulle-part'));
        self::assertSame(['status' => 404], $this->get('/api/cms/page?path=/admin/pages'), 'The back office is not a page.');
        self::assertSame(200, $this->get('/api/cms/page?path=/p'.$frenchOnly.'-fr')['status']);
    }

    public function testTheConfiguredNotFoundPageIsThePayloadOfA404WithItsFlag(): void
    {
        $standIn = $this->aPage('Introuvable', 'Not found');
        $this->settings()->set(CmsSettings::NOT_FOUND_PAGE, (string) $standIn);

        $payload = $this->get('/api/cms/page?path=/nulle-part');

        self::assertSame(404, $this->client->getResponse()->getStatusCode());
        self::assertSame(404, $payload['status']);
        self::assertTrue($payload['standIn']);
        self::assertTrue($payload['head']['standIn']);
        self::assertSame('Introuvable', $payload['page']['title']);
        self::assertSame('noindex', $this->client->getResponse()->headers->get('X-Robots-Tag'));

        self::assertSame(['status' => 404], $this->get('/api/cms/page?path=/admin/x'), 'No stand-in on a reserved path.');
    }

    public function testAPathMissingOrNotStartingWithASlashIsABadRequest(): void
    {
        foreach (['/api/cms/page', '/api/cms/page?path=', '/api/cms/page?path=atelier', '/api/cms/page?path[]=/a'] as $uri) {
            self::assertSame(['status' => 400], $this->get($uri), $uri);
            self::assertSame(400, $this->client->getResponse()->getStatusCode(), $uri);
            self::assertSame('noindex', $this->client->getResponse()->headers->get('X-Robots-Tag'), $uri);
        }
    }

    public function testTheRoutesAreNamedAsTheyAreDocumented(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(\Symfony\Component\Routing\RouterInterface::class, $router);

        self::assertSame('/api/cms/page', $router->generate('cms.api.page'));
        self::assertSame('/api/cms/menus/footer', $router->generate('cms.api.menu', ['code' => 'footer']));
    }

    public function testOnlyGetAndHeadAreServed(): void
    {
        $page = $this->aPage('Atelier', 'Workshop');

        $this->client->request('POST', '/api/cms/page?path=/p'.$page.'-fr');
        self::assertSame(405, $this->client->getResponse()->getStatusCode());

        $this->client->request('POST', '/api/cms/menus/footer');
        self::assertSame(405, $this->client->getResponse()->getStatusCode());

        $this->client->request('HEAD', '/api/cms/page?path=/p'.$page.'-fr');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
    }

    public function testAClosedSiteAnswers503InJsonOnEveryRouteOfTheApi(): void
    {
        $page = $this->aPage('Atelier', 'Workshop');
        $this->settings()->set(CmsSettings::MAINTENANCE_ACTIVE, '1');

        foreach ([['GET', '/api/cms/page?path=/p'.$page.'-fr'], ['GET', '/api/cms/menus/footer'], ['POST', '/api/cms/forms/contact']] as [$method, $uri]) {
            $this->client->request($method, $uri);
            $response = $this->client->getResponse();

            self::assertSame(503, $response->getStatusCode(), $uri);
            self::assertSame(['status' => 503], json_decode((string) $response->getContent(), true), $uri);
            self::assertStringStartsWith('application/json', (string) $response->headers->get('Content-Type'), $uri);
            self::assertSame((string) CmsSettings::RETRY_AFTER, $response->headers->get('Retry-After'), $uri);
            self::assertSame('noindex', $response->headers->get('X-Robots-Tag'), $uri);
            self::assertTrue($response->headers->hasCacheControlDirective('no-store'), $uri);
        }
    }

    public function testAnAddressOfTheAllowlistReachesTheApiOfAClosedSite(): void
    {
        $page = $this->aPage('Atelier', 'Workshop');
        $this->settings()->set(CmsSettings::MAINTENANCE_ACTIVE, '1');
        $this->settings()->set(CmsSettings::MAINTENANCE_ALLOWLIST, '127.0.0.1');

        $this->client->request('GET', '/api/cms/page?path=/p'.$page.'-fr');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
    }

    public function testAClosedSiteKeepsTheHtmlStandInOnAPage(): void
    {
        $page = $this->aPage('Atelier', 'Workshop');
        $this->settings()->set(CmsSettings::MAINTENANCE_ACTIVE, '1');

        $this->client->request('GET', '/p'.$page.'-fr');
        $response = $this->client->getResponse();

        self::assertSame(503, $response->getStatusCode());
        self::assertStringContainsString('<title>', (string) $response->getContent());
        self::assertStringStartsWith('text/html', (string) $response->headers->get('Content-Type'));
        self::assertSame((string) CmsSettings::RETRY_AFTER, $response->headers->get('Retry-After'));
    }

    public function testAPageCarriesItsCacheTagsAndIsSharedOnlyWithATtlAndNoSession(): void
    {
        $page = $this->aPage('Atelier', 'Workshop');
        $other = $this->aPage('Autre', 'Other');
        $uri = '/api/cms/page?path=/p'.$page.'-fr';

        $this->settings()->set(CmsSettings::HTTP_CACHE_TTL, '0');
        $this->client->request('GET', $uri);
        $off = $this->client->getResponse();
        self::assertStringContainsString('cms-page-'.$page, (string) $off->headers->get('Cache-Tag'));
        self::assertStringNotContainsString('cms-page-'.$other, (string) $off->headers->get('Cache-Tag'));
        self::assertStringContainsString('cms-page-'.$page, (string) $off->headers->get('Surrogate-Key'));
        self::assertStringContainsString('no-store', (string) $off->headers->get('Cache-Control'));

        $this->settings()->set(CmsSettings::HTTP_CACHE_TTL, '600');
        $this->client->request('GET', $uri);
        $shared = $this->client->getResponse();
        self::assertSame('600', (string) $shared->headers->getCacheControlDirective('s-maxage'));
        self::assertTrue($shared->headers->getCacheControlDirective('public'));

        $this->client->getCookieJar()->set(new Cookie('MOCKSESSID', 'abc'));
        $this->client->request('GET', $uri);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'), 'A visitor with a session is never given a shared answer.');
    }

    public function testAMenuIsGivenInTwoLanguagesAndAnUnknownLocaleIsNotFound(): void
    {
        $this->aMenu();

        $french = $this->get('/api/cms/menus/api-5g1');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame('application/json', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertSame('noindex', $this->client->getResponse()->headers->get('X-Robots-Tag'));
        self::assertSame('fr_FR', $french['locale'], 'The language of the visitor when none is asked.');
        self::assertSame('Contact', $french['items'][0]['label']);
        self::assertSame('Nos offres', $french['items'][0]['children'][0]['label']);

        $english = $this->get('/api/cms/menus/api-5g1?locale=en_US');
        self::assertSame('en_US', $english['locale']);
        self::assertSame(['code', 'locale', 'items'], array_keys($english));
        self::assertSame('Contact us', $english['items'][0]['label']);

        self::assertSame('fr_FR', $this->get('/api/cms/menus/api-5g1?locale=')['locale'], 'An empty locale is none.');
        self::assertSame(['status' => 404], $this->get('/api/cms/menus/api-5g1?locale=fr'), 'A locale, not a code.');
        self::assertSame(['status' => 404], $this->get('/api/cms/menus/api-5g1?locale=de_DE'));
        self::assertSame(404, $this->client->getResponse()->getStatusCode());
        self::assertSame('noindex', $this->client->getResponse()->headers->get('X-Robots-Tag'));

        self::assertSame(['code' => 'nowhere', 'locale' => 'fr_FR', 'items' => []], $this->get('/api/cms/menus/nowhere'));
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
    }

    public function testAMenuCarriesTheTagsOfTheMenusAndIsSharedWithATtl(): void
    {
        $this->aMenu();
        $this->settings()->set(CmsSettings::HTTP_CACHE_TTL, '600');

        $this->client->request('GET', '/api/cms/menus/api-5g1');
        $response = $this->client->getResponse();

        self::assertStringContainsString('cms-menu', (string) $response->headers->get('Cache-Tag'));
        self::assertSame('600', (string) $response->headers->getCacheControlDirective('s-maxage'));
    }

    public function testAPageHoldingAFormIsGivenWithTheFormDrawn(): void
    {
        // The block draws the route `cms.form.submit`, which the bundle now declares (lot 5G2): the form is in the document, with
        // the address it posts to, its stamp and its trap.
        $page = $this->aPage('Contact', 'Contact', html: '<p>Avant</p><div data-cms-partial="cms-form" data-props="{&quot;form&quot;:1}"></div><p>Après</p>');
        $this->connection()->insert('cms_form', ['code' => 'contact-5g1', 'active' => 1, 'recipients' => 'a@example.test']);
        $formId = (int) $this->connection()->lastInsertId();
        $this->connection()->insert('cms_form_i18n', ['id' => $formId, 'locale' => 'fr_FR', 'title' => 'Écrivez-nous']);
        $this->connection()->insert('cms_form_field', ['form_id' => $formId, 'position' => 0, 'type' => 'email', 'name' => 'email', 'required' => 1]);
        $this->connection()->insert('cms_form_field_i18n', ['id' => (int) $this->connection()->lastInsertId(), 'locale' => 'fr_FR', 'label' => 'Courriel']);
        $this->connection()->update(DbalPageContentRows::TABLE, ['published_html' => '<p>Avant</p><div data-cms-partial="cms-form" data-props="{&quot;form&quot;:'.$formId.'}"></div><p>Après</p>'], ['page_id' => $page]);

        $payload = $this->get('/api/cms/page?path=/p'.$page.'-fr');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringStartsWith('<p>Avant</p>', $payload['html']);
        self::assertStringEndsWith('<p>Après</p>', $payload['html']);
        self::assertStringContainsString('<form', $payload['html']);
        self::assertStringContainsString('action="/cms-form/contact-5g1"', $payload['html']);
        self::assertStringContainsString('name="form_stamp"', $payload['html']);
        self::assertStringContainsString('Écrivez-nous', $payload['html']);
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $uri): array
    {
        $this->client->request('GET', $uri);

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<string>|null $published
     */
    private function aPage(string $french, string $english, ?string $address = null, ?array $published = null, ?string $html = null): int
    {
        $connection = $this->connection();
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1]);
        $page = (int) $connection->lastInsertId();

        foreach (['fr_FR' => $french, 'en_US' => $english] as $locale => $title) {
            $connection->insert(DbalPageRows::TEXTS, ['id' => $page, 'locale' => $locale, 'title' => $title]);

            if (null === $published || \in_array($locale, $published, true)) {
                $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $page, 'locale' => $locale, 'published_html' => $html ?? '<p>Corps '.$title.'</p>', 'published_at' => '2026-01-02 10:00:00']);
            }

            $this->address()->write($page, $locale, null !== $address && 'fr_FR' === $locale ? $address : 'p'.$page.'-'.strtolower(substr($locale, 0, 2)));
        }

        return $page;
    }

    private function aMenu(): void
    {
        $menus = self::getContainer()->get('test.'.MenuRows::class);
        self::assertInstanceOf(MenuRows::class, $menus);
        $menuId = $menus->addMenu('api-5g1', '', true);
        $contact = $menus->addEntry($menuId, new MenuEntryValues(0, 1, 'url', null, 'https://example.com/contact', true), ['fr_FR' => 'Contact', 'en_US' => 'Contact us']);
        $menus->addEntry($menuId, new MenuEntryValues($contact, 1, 'url', null, 'https://example.com/plans'), ['fr_FR' => 'Nos offres', 'en_US' => 'Our plans']);
        $cache = self::getContainer()->get('test.'.MenuCache::class);
        self::assertInstanceOf(MenuCache::class, $cache);
        $cache->invalidate();
    }

    private function address(): PageAddresses
    {
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);

        return $addresses;
    }

    private function settings(): SettingStore
    {
        $store = self::getContainer()->get('test.'.SettingStore::class);
        self::assertInstanceOf(SettingStore::class, $store);

        return $store;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function clean(): void
    {
        foreach (['cms_form_field_i18n', 'cms_form_field', 'cms_form_i18n', 'cms_form', 'cms_menu_item_i18n', 'cms_menu_item', 'cms_menu_i18n', 'cms_menu', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', 'cms_setting'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}

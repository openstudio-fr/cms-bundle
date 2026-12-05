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

use App\Tests\Support\Html;
use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Menu\MenuTargetResolver;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenuEntry;
use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Sitemap\SitemapCache;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Tests\Contract\Front\HomeLinksContract;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Where the menu, the sitemap and the search link the home page of each language on a Symfony host with no domain
 * per language: on the root in French (the default), on its own address in English, which the root does not serve.
 * The sitemap and the search page go through the whole HTTP cycle.
 */
final class HomeLinksTest extends WebTestCase
{
    use HomeLinksContract;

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

    public function testTheSitemapAndThePageGiveTheHomePageOfEnglishTheSameAddress(): void
    {
        $pages = $this->aHomePageAndAnother($this->token());
        $address = $this->addressOfPage($pages['home'], 'en_US');

        $this->client->request('GET', '/'.$address);
        self::assertResponseStatusCodeSame(200);
        $head = new Html((string) $this->client->getResponse()->getContent());
        $hreflang = [];

        foreach ($head->all('//link[@rel="alternate"][@hreflang]') as $link) {
            $hreflang[$link->getAttribute('hreflang')] = (string) parse_url($link->getAttribute('href'), \PHP_URL_PATH);
        }

        ksort($hreflang);
        self::assertSame(['en-US' => '/'.$address, 'fr-FR' => '/', 'x-default' => '/'], $hreflang);
        unset($hreflang['x-default']);

        $this->client->request('GET', '/sitemap.xml');
        self::assertResponseStatusCodeSame(200);
        $document = new \DOMDocument();
        self::assertTrue($document->loadXML((string) $this->client->getResponse()->getContent()));
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xpath->registerNamespace('x', 'http://www.w3.org/1999/xhtml');

        $english = $xpath->query('/s:urlset/s:url[s:loc="https://demo.example/'.$address.'"]');
        self::assertSame(1, $english?->length, 'The home page of English has its entry on its own address.');
        $alternates = [];

        foreach ($xpath->query('x:link', $english?->item(0)) ?: [] as $link) {
            \assert($link instanceof \DOMElement);
            $alternates[$link->getAttribute('hreflang')] = (string) parse_url($link->getAttribute('href'), \PHP_URL_PATH);
        }

        ksort($alternates);
        self::assertSame($hreflang, $alternates, 'The xhtml:link of the sitemap and the hreflang of the page agree.');
        self::assertSame(1, $xpath->query('/s:urlset/s:url[s:loc="https://demo.example/"]')?->length, 'French is on the root.');
    }

    protected function languagesOfTheSite(): array
    {
        return ['fr_FR', 'en_US'];
    }

    protected function rootServesTheSecondLanguage(): bool
    {
        return false;
    }

    protected function aHomePageAndAnother(string $token): array
    {
        $home = $this->storePage(['fr_FR' => 'Accueil '.$token, 'en_US' => 'Home '.$token]);
        $other = $this->storePage(['fr_FR' => 'Autre '.$token, 'en_US' => 'Other '.$token]);
        $this->store()->set(CmsSettings::HOME_PAGE, (string) $home);
        $this->cache()->invalidate();

        return ['home' => $home, 'other' => $other];
    }

    protected function addressOfPage(int $pageId, string $locale): string
    {
        $address = self::getContainer()->get('test.'.PageAddresses::class)->current($pageId, $locale);
        self::assertNotNull($address);

        return $address;
    }

    protected function menuLinkOf(int $pageId, string $locale): ?string
    {
        return self::getContainer()->get('test.'.MenuTargetResolver::class)->resolve(new StoredMenuEntry(1, 1, 0, 0, 'page', $pageId, null, false, true, [], null, null), $locale)->url;
    }

    protected function sitemapOfTheSite(): string
    {
        $this->client->request('GET', '/sitemap.xml');
        self::assertResponseStatusCodeSame(200);

        return (string) $this->client->getResponse()->getContent();
    }

    protected function searchLinksOf(string $word, string $locale): array
    {
        $request = Request::create('/search?q='.$word);
        $request->attributes->set('_locale', $locale);
        $response = self::$kernel?->handle($request);
        self::assertNotNull($response);
        self::assertSame(200, $response->getStatusCode());

        return array_map(static fn (\DOMElement $link): string => $link->getAttribute('href'), (new Html((string) $response->getContent()))->all(Html::with('cms-search__result-link', 'a')));
    }

    private function token(): string
    {
        return 'zq'.bin2hex(random_bytes(4));
    }

    /**
     * @param array<string, string> $titles by locale
     */
    private function storePage(array $titles): int
    {
        $connection = $this->connection();
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1, 'page_type' => 'default']);
        $id = (int) $connection->lastInsertId();
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        $search = self::getContainer()->get('test.'.PageSearchRows::class);

        foreach ($titles as $locale => $title) {
            $connection->insert(DbalPageRows::TEXTS, ['id' => $id, 'locale' => $locale, 'title' => $title]);
            $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $id, 'locale' => $locale, 'published_html' => '<p>'.$title.'</p>', 'published_at' => '2026-01-02 10:00:00']);
            $addresses->write($id, $locale, 'p'.$id.'-'.strtolower(substr($locale, 0, 2)));
            $search->index($id, $locale, $title);
        }

        return $id;
    }

    private function clean(): void
    {
        $connection = $this->connection();

        foreach (['cms_page_search', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', 'cms_setting'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }

        $this->cache()->invalidate();
    }

    private function cache(): SitemapCache
    {
        $cache = self::getContainer()->get('test.'.SitemapCache::class);
        \assert($cache instanceof SitemapCache);

        return $cache;
    }

    private function store(): SettingStore
    {
        $store = self::getContainer()->get('test.'.SettingStore::class);
        \assert($store instanceof SettingStore);

        return $store;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

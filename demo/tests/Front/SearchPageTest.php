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
use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The search page on a Symfony host: `/search` and `/recherche` served by the core, over the pages of the site in the
 * language of the visitor, `noindex, follow`. The host has no shop, so no condition keeps the path from its pages.
 */
final class SearchPageTest extends WebTestCase
{
    private KernelBrowser $client;

    /** @var array<string, int> */
    private array $pages = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->clean();
        $this->pages['apple'] = $this->storePage(['fr_FR' => 'Pomme rouge', 'en_US' => 'Red apple'], ['fr_FR' => 'pomme rouge verger', 'en_US' => 'red apple orchard']);
        $this->pages['pear'] = $this->storePage(['fr_FR' => 'Poire verte', 'en_US' => 'Green pear'], ['fr_FR' => 'poire verte verger', 'en_US' => 'green pear orchard']);
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    public function testBothPathsAnswerWithTheResultsOfTheSiteNoindexAndFollow(): void
    {
        foreach (['/search', '/recherche'] as $path) {
            $this->client->request('GET', $path.'?q=verger');
            $response = $this->client->getResponse();
            $page = new Html((string) $response->getContent());

            self::assertSame(200, $response->getStatusCode(), $path);
            self::assertSame('noindex, follow', $response->headers->get('X-Robots-Tag'), $path);
            self::assertSame(['Poire verte', 'Pomme rouge'], $this->sorted($page->texts(Html::with('cms-search__result-link', 'a'))), $path.': the two pages, in French.');
            self::assertSame('2 page(s) found', $page->text(Html::with('cms-search__count')), $path);
        }
    }

    public function testTheResultsAreThoseOfTheLanguageOfTheVisitorAndLinkToItsAddresses(): void
    {
        $french = $this->search('/search?q=pomme', null);
        $english = $this->search('/search?q=apple', 'en_US');

        self::assertSame(['Pomme rouge'], $french->texts(Html::with('cms-search__result-link', 'a')));
        self::assertSame(['/p'.$this->pages['apple'].'-fr'], array_map(static fn (\DOMElement $link): string => (string) parse_url($link->getAttribute('href'), \PHP_URL_PATH), $french->all(Html::with('cms-search__result-link', 'a'))));
        self::assertSame(['Red apple'], $english->texts(Html::with('cms-search__result-link', 'a')));
        self::assertSame(['/p'.$this->pages['apple'].'-en'], array_map(static fn (\DOMElement $link): string => (string) parse_url($link->getAttribute('href'), \PHP_URL_PATH), $english->all(Html::with('cms-search__result-link', 'a'))));
        self::assertSame([], $this->search('/search?q=pomme', 'en_US')->texts(Html::with('cms-search__result-link', 'a')), 'A word of French finds nothing in English.');
    }

    public function testAWordNothingMatchesAndATooShortWordAreSaid(): void
    {
        self::assertSame(1, $this->search('/search?q=introuvable', null)->count(Html::with('cms-search__notice')));
        self::assertSame(0, $this->search('/search?q=introuvable', null)->count(Html::with('cms-search__results')));
        self::assertSame(1, $this->search('/search?q=p', null)->count(Html::with('cms-search__notice')));
    }

    public function testTheSearchPageComesAfterTheRoutesOfTheApplication(): void
    {
        // A route of the application on `/search` has the default priority, 0, above the -100 of the search page: it is matched first.
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(\Symfony\Component\Routing\RouterInterface::class, $router);
        $names = array_keys($router->getRouteCollection()->all());

        self::assertGreaterThan((int) array_search('app_login', $names, true), (int) array_search('cms.search', $names, true));
        self::assertGreaterThan((int) array_search('app_logout', $names, true), (int) array_search('cms.search', $names, true));
    }

    public function testTheSearchPathIsReservedToTheSearchPage(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(\Symfony\Component\Routing\RouterInterface::class, $router);

        self::assertSame('/search', $router->generate('cms.search', ['cmsSearchPath' => 'search']));
        self::assertSame('/recherche', $router->generate('cms.search', ['cmsSearchPath' => 'recherche']));
        self::assertSame('', (string) $router->getRouteCollection()->get('cms.search')?->getCondition(), 'No expression to compile on a host with no shop.');
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }

    private function search(string $uri, ?string $locale): Html
    {
        $request = Request::create($uri);

        if (null !== $locale) {
            $request->attributes->set('_locale', $locale);
        }

        $response = self::$kernel?->handle($request);
        self::assertNotNull($response);
        self::assertSame(200, $response->getStatusCode());

        return new Html((string) $response->getContent());
    }

    /**
     * @param array<string, string> $titles by locale
     * @param array<string, string> $texts  by locale, what the search reads
     */
    private function storePage(array $titles, array $texts): int
    {
        $connection = $this->connection();
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1, 'page_type' => 'default']);
        $id = (int) $connection->lastInsertId();
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        $search = self::getContainer()->get('test.'.PageSearchRows::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);
        self::assertInstanceOf(PageSearchRows::class, $search);

        foreach ($titles as $locale => $title) {
            $connection->insert(DbalPageRows::TEXTS, ['id' => $id, 'locale' => $locale, 'title' => $title]);
            $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $id, 'locale' => $locale, 'published_html' => '<p>'.$texts[$locale].'</p>', 'published_at' => '2026-01-02 10:00:00']);
            $addresses->write($id, $locale, 'p'.$id.'-'.strtolower(substr($locale, 0, 2)));
            $search->index($id, $locale, $title.' '.$texts[$locale]);
        }

        return $id;
    }

    private function clean(): void
    {
        $connection = $this->connection();

        foreach (['cms_page_search', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', 'cms_setting'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

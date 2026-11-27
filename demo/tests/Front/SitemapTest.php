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
use OpenStudio\CmsBundle\Sitemap\SitemapCache;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * `/sitemap.xml` on a Symfony application: the pages in the two languages of the site, the language where a
 * page is noindex left out of its entry and of the alternates of the others.
 */
final class SitemapTest extends WebTestCase
{
    private const string SITEMAP = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    private const string XHTML = 'http://www.w3.org/1999/xhtml';

    public function testTheSitemapListsEveryAdvertisedLanguageOfEveryPageAsXml(): void
    {
        $client = self::createClient();
        $this->clean();
        $both = $this->aPage(['fr_FR' => 'both-fr', 'en_US' => 'both-en']);
        $noindexInEnglish = $this->aPage(['fr_FR' => 'seul-fr', 'en_US' => 'only-en'], noindex: ['en_US']);
        $frenchOnly = $this->aPage(['fr_FR' => 'francais'], published: ['fr_FR']);

        $client->request('GET', '/sitemap.xml');

        self::assertResponseStatusCodeSame(200);
        self::assertSame('application/xml; charset=UTF-8', $client->getResponse()->headers->get('Content-Type'));

        $document = new \DOMDocument();
        self::assertTrue($document->loadXML((string) $client->getResponse()->getContent()), 'The sitemap is well formed.');
        self::assertSame('urlset', $document->documentElement?->localName);
        self::assertSame(self::SITEMAP, $document->documentElement?->namespaceURI);

        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('s', self::SITEMAP);
        $xpath->registerNamespace('x', self::XHTML);

        $locs = [];

        foreach ($xpath->query('/s:urlset/s:url/s:loc') ?: [] as $loc) {
            $locs[] = (string) $loc->textContent;
        }

        sort($locs);
        self::assertSame([
            'https://demo.example/both-en',
            'https://demo.example/both-fr',
            'https://demo.example/francais',
            'https://demo.example/seul-fr',
        ], $locs, 'Two pages in two languages, a noindex language and an unpublished one left out.');

        $alternates = [];

        foreach ($xpath->query('/s:urlset/s:url[s:loc="https://demo.example/both-fr"]/x:link') ?: [] as $link) {
            \assert($link instanceof \DOMElement);
            $alternates[$link->getAttribute('hreflang')] = $link->getAttribute('href');
        }

        ksort($alternates);
        self::assertSame(['en-US' => 'https://demo.example/both-en', 'fr-FR' => 'https://demo.example/both-fr'], $alternates);

        $lone = $xpath->query('/s:urlset/s:url[s:loc="https://demo.example/seul-fr"]/x:link');
        self::assertSame(1, $lone?->length, 'The noindex English version is not an alternate of the French one.');
        self::assertSame(0, $xpath->query('/s:urlset/s:url[s:loc="https://demo.example/only-en"]')?->length);
        unset($both, $noindexInEnglish, $frenchOnly);
    }

    public function testALanguageWithNoAddressIsLeftOutAndTheRestStays(): void
    {
        $client = self::createClient();
        $this->clean();
        $page = $this->aPage(['fr_FR' => 'sans-anglais-fr', 'en_US' => 'sans-anglais-en']);
        $this->connection()->executeStatement('DELETE FROM cms_address WHERE address = ?', ['sans-anglais-en']);

        $client->request('GET', '/sitemap.xml');

        $body = (string) $client->getResponse()->getContent();
        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('https://demo.example/sans-anglais-fr', $body);
        self::assertStringNotContainsString('sans-anglais-en', $body);
        self::assertSame(1, substr_count($body, 'xhtml:link'), 'Only the French alternate: the page has no English address.');
        unset($page);
    }

    private function clean(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM '.DbalPageContentRows::TABLE);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TEXTS);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
        $connection->executeStatement('DELETE FROM cms_address');
        $cache = self::getContainer()->get('test.'.SitemapCache::class);
        \assert($cache instanceof SitemapCache);
        $cache->invalidate();
    }

    /**
     * @param array<string, string> $addresses by locale
     * @param list<string>|null     $published
     * @param list<string>          $noindex
     */
    private function aPage(array $addresses, ?array $published = null, array $noindex = []): int
    {
        $connection = $this->connection();
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1]);
        $id = (int) $connection->lastInsertId();
        $service = self::getContainer()->get('test.'.PageAddresses::class);
        \assert($service instanceof PageAddresses);

        foreach ($addresses as $locale => $address) {
            $connection->insert(DbalPageRows::TEXTS, ['id' => $id, 'locale' => $locale, 'title' => $address, 'noindex' => \in_array($locale, $noindex, true) ? 1 : 0]);

            if (null === $published || \in_array($locale, $published, true)) {
                $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $id, 'locale' => $locale, 'published_html' => '<p>x</p>', 'published_at' => '2026-01-02 10:00:00']);
            }

            $service->write($id, $locale, $address);
        }

        return $id;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

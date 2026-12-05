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

namespace App\Tests\Page\Head;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Page\CmsPageRenderer;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaLibrary;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Theme\FrontTheme;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;

/**
 * The head of a page printed by a Symfony application: a page and its parent stored through the DBAL
 * ports, drawn by the renderer of the core in the default theme of the bundle, every tag read back from
 * the HTML.
 */
final class PageHeadPrintingTest extends KernelTestCase
{
    private int $parent;

    private int $page;

    private int $image;

    private int $shareImage;

    protected function setUp(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM '.DbalPageContentRows::TABLE);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TEXTS);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
        $connection->executeStatement('DELETE FROM cms_address');
        $connection->executeStatement('DELETE FROM '.DbalMediaLibrary::TABLE);

        $library = self::getContainer()->get('test.'.MediaLibrary::class);
        self::assertInstanceOf(MediaLibrary::class, $library);
        $this->image = $library->store(MediaFiles::raster('png'), 'Page', 'fr_FR')->id;
        $this->shareImage = $library->store(MediaFiles::raster('png'), 'Share', 'fr_FR')->id;

        $this->parent = $this->storePage(0, null);
        $this->page = $this->storePage($this->parent, $this->image);
        $this->texts($this->parent, 'fr_FR', ['title' => 'Services']);
        $this->texts($this->page, 'fr_FR', [
            'title' => 'Audit <"de" & sécurité>',
            'meta_title' => 'Audit pour Google',
            'meta_description' => 'Ce que l\'audit couvre',
            'og_title' => 'Faites auditer',
            'og_description' => 'Un audit en deux jours',
            'og_image_id' => $this->shareImage,
            'twitter_card' => 'summary',
            'canonical' => 'https://www.example.com/audit',
            'noindex' => 0,
            'nofollow' => 1,
        ]);
        $this->texts($this->page, 'en_US', ['title' => 'Audit']);
        $this->publish($this->parent, 'fr_FR');
        $this->publish($this->page, 'fr_FR');
        $this->publish($this->page, 'en_US');
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);
        $addresses->write($this->parent, 'fr_FR', 'services');
        $addresses->write($this->page, 'fr_FR', 'services/audit');
        $addresses->write($this->page, 'en_US', 'en/audit');
    }

    public function testEveryTagOfThePageIsReadBackFromTheHtmlOfTheDefaultTheme(): void
    {
        $document = $this->drawn('fr_FR');
        $head = $document->filterXpath('//head');

        self::assertSame('fr', $document->filterXpath('//html')->attr('lang'));
        self::assertSame('Audit pour Google', $head->filterXpath('.//title')->text());
        self::assertSame('Ce que l\'audit couvre', $head->filterXpath('.//meta[@name="description"]')->attr('content'));
        self::assertSame('index, nofollow', $head->filterXpath('.//meta[@name="robots"]')->attr('content'));
        self::assertSame('https://www.example.com/audit', $head->filterXpath('.//link[@rel="canonical"]')->attr('href'));
        self::assertSame('https://www.example.com/audit', $head->filterXpath('.//meta[@property="og:url"]')->attr('content'));
        self::assertSame(['fr-FR' => 'https://demo.example/services/audit', 'en-US' => 'https://demo.example/en/audit', 'x-default' => 'https://demo.example/services/audit'], $this->alternates($head));
        self::assertSame('article', $head->filterXpath('.//meta[@property="og:type"]')->attr('content'));
        self::assertSame('Faites auditer', $head->filterXpath('.//meta[@property="og:title"]')->attr('content'));
        self::assertSame('Un audit en deux jours', $head->filterXpath('.//meta[@property="og:description"]')->attr('content'));
        self::assertSame('fr_FR', $head->filterXpath('.//meta[@property="og:locale"]')->attr('content'));
        self::assertSame('OpenStudio CMS demo', $head->filterXpath('.//meta[@property="og:site_name"]')->attr('content'));
        self::assertSame('summary', $head->filterXpath('.//meta[@name="twitter:card"]')->attr('content'));
        self::assertSame('Faites auditer', $head->filterXpath('.//meta[@name="twitter:title"]')->attr('content'));
        self::assertSame('Un audit en deux jours', $head->filterXpath('.//meta[@name="twitter:description"]')->attr('content'));

        $shown = $this->absoluteImage($this->shareImage);
        self::assertSame($shown, $head->filterXpath('.//meta[@property="og:image"]')->attr('content'));
        self::assertSame($shown, $head->filterXpath('.//meta[@name="twitter:image"]')->attr('content'));
        self::assertStringStartsWith('https://demo.example/', $shown);
    }

    public function testTheStructuredDataAndTheTrailAreDecodedFromTheScript(): void
    {
        $scripts = $this->drawn('fr_FR')->filterXpath('//head//script[@type="application/ld+json"]');
        self::assertCount(1, $scripts);

        $graph = json_decode($scripts->text('', false), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame('WebPage', $graph[0]['@type']);
        self::assertSame('https://demo.example/services/audit', $graph[0]['url']);
        self::assertSame('Audit <"de" & sécurité>', $graph[0]['name']);
        self::assertSame('Ce que l\'audit couvre', $graph[0]['description']);
        self::assertSame('BreadcrumbList', $graph[1]['@type']);
        self::assertSame([
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Services', 'item' => 'https://demo.example/services'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Audit <"de" & sécurité>', 'item' => 'https://demo.example/services/audit'],
        ], $graph[1]['itemListElement']);
    }

    public function testAPageWithoutSeoFieldsFallsBackOnTheSiteAndItsOwnAddress(): void
    {
        $bare = $this->storePage(0, null);
        $this->texts($bare, 'en_US', ['title' => 'Bare']);
        $this->publish($bare, 'en_US');
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);
        $addresses->write($bare, 'en_US', 'en/bare');

        $document = $this->drawn('en_US', $bare);
        $head = $document->filterXpath('//head');

        self::assertSame('en', $document->filterXpath('//html')->attr('lang'));
        self::assertSame('Bare', $head->filterXpath('.//title')->text());
        self::assertSame('A Symfony application that runs the product without Thelia', $head->filterXpath('.//meta[@name="description"]')->attr('content'));
        self::assertCount(0, $head->filterXpath('.//meta[@name="robots"]'));
        self::assertSame('https://demo.example/en/bare', $head->filterXpath('.//link[@rel="canonical"]')->attr('href'));
        self::assertSame('summary_large_image', $head->filterXpath('.//meta[@name="twitter:card"]')->attr('content'));
        self::assertCount(0, $head->filterXpath('.//meta[@property="og:image"]'));
        self::assertSame('Bare', $head->filterXpath('.//meta[@property="og:title"]')->attr('content'));
        self::assertSame(['en-US' => 'https://demo.example/en/bare'], $this->alternates($head), 'One language, and it is not the default one: no x-default.');
    }

    public function testALayoutDrawnWithoutAHeadKeepsItsOwnTitleBlockAndPrintsNoPageTag(): void
    {
        $theme = self::getContainer()->get('test.'.FrontTheme::class);
        self::assertInstanceOf(FrontTheme::class, $theme);

        $html = $theme->render('base.html.twig');

        self::assertStringContainsString('<title></title>', $html);
        self::assertStringContainsString('<html lang="en">', $html);
        self::assertStringNotContainsString('og:title', $html);
        self::assertStringNotContainsString('application/ld+json', $html);
    }

    /**
     * @return array<string, string>
     */
    private function alternates(Crawler $head): array
    {
        $found = [];

        foreach ($head->filterXpath('.//link[@rel="alternate"]') as $node) {
            $found[$node->getAttribute('hreflang')] = $node->getAttribute('href');
        }

        return $found;
    }

    private function drawn(string $locale, ?int $pageId = null): Crawler
    {
        $page = self::getContainer()->get('test.'.PublishedPageRepository::class)->find($pageId ?? $this->page, $locale);
        self::assertNotNull($page);
        $renderer = self::getContainer()->get('test.'.CmsPageRenderer::class);
        self::assertInstanceOf(CmsPageRenderer::class, $renderer);

        return new Crawler($renderer->render($page));
    }

    private function absoluteImage(int $imageId): string
    {
        $library = self::getContainer()->get(CmsMediaLibrary::class);
        self::assertInstanceOf(CmsMediaLibrary::class, $library);
        $record = $library->find($imageId);
        self::assertNotNull($record);

        return 'https://demo.example'.$library->publicUrl($record);
    }

    private function storePage(int $parent, ?int $imageId): int
    {
        $this->connection()->insert(DbalPageRows::TABLE, ['parent' => $parent, 'visible' => 1, 'image_id' => $imageId]);

        return (int) $this->connection()->lastInsertId();
    }

    /**
     * @param array<string, int|string|null> $columns
     */
    private function texts(int $pageId, string $locale, array $columns): void
    {
        $this->connection()->insert(DbalPageRows::TEXTS, ['id' => $pageId, 'locale' => $locale] + $columns);
    }

    private function publish(int $pageId, string $locale): void
    {
        $this->connection()->insert(DbalPageContentRows::TABLE, ['page_id' => $pageId, 'locale' => $locale, 'published_html' => '<p>Texte</p>', 'published_at' => '2026-01-02 10:00:00']);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

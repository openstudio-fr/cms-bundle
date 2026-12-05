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

namespace OpenStudio\CmsBundle\Tests\Unit\Page\Head;

use OpenStudio\CmsBundle\Page\Head\PageHead;
use OpenStudio\CmsBundle\Page\Head\PageHeadAlternate;
use OpenStudio\CmsBundle\Page\Head\PageHeadCrumb;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The partial that prints a head, on a head built by hand: every tag, what is left out when a value is
 * empty, the escaping of text in an attribute and in a script.
 */
final class PageHeadPartialTest extends TestCase
{
    private const string NASTY = '"<\'&';

    public function testEveryTagIsPrintedFromTheHead(): void
    {
        $head = $this->crawl($this->head(xDefault: 'https://site.example/default'));

        self::assertSame('Titre de la page', $head->filter('title')->text());
        self::assertSame('Une description', $head->filter('meta[name="description"]')->attr('content'));
        self::assertSame('noindex, follow', $head->filter('meta[name="robots"]')->attr('content'));
        self::assertSame('https://site.example/page', $head->filter('link[rel="canonical"]')->attr('href'));
        self::assertSame(['fr-FR' => 'https://site.example/page', 'en-US' => 'https://site.example/en/page', 'x-default' => 'https://site.example/default'], $this->alternates($head));
        self::assertSame('article', $head->filter('meta[property="og:type"]')->attr('content'));
        self::assertSame('https://site.example/page', $head->filter('meta[property="og:url"]')->attr('content'));
        self::assertSame('Partage', $head->filter('meta[property="og:title"]')->attr('content'));
        self::assertSame('Pour partager', $head->filter('meta[property="og:description"]')->attr('content'));
        self::assertSame('https://site.example/a.jpg', $head->filter('meta[property="og:image"]')->attr('content'));
        self::assertSame('fr_FR', $head->filter('meta[property="og:locale"]')->attr('content'));
        self::assertSame('La boutique', $head->filter('meta[property="og:site_name"]')->attr('content'));
        self::assertSame('summary', $head->filter('meta[name="twitter:card"]')->attr('content'));
        self::assertSame('Partage', $head->filter('meta[name="twitter:title"]')->attr('content'));
        self::assertSame('Pour partager', $head->filter('meta[name="twitter:description"]')->attr('content'));
        self::assertSame('https://site.example/a.jpg', $head->filter('meta[name="twitter:image"]')->attr('content'));
    }

    public function testWhatTheHeadDoesNotCarryIsNotPrinted(): void
    {
        $head = $this->crawl($this->head(description: '', metaRobots: null, shareImage: null, shareDescription: '', xDefault: null, alternates: [], siteName: '', breadcrumb: []));

        self::assertCount(0, $head->filter('meta[name="description"]'));
        $noCanonical = $this->crawl($this->head(canonical: ''));
        self::assertCount(0, $noCanonical->filter('link[rel="canonical"]'));
        self::assertCount(0, $noCanonical->filter('meta[property="og:url"]'));
        self::assertCount(0, $head->filter('meta[name="robots"]'));
        self::assertCount(0, $head->filter('meta[property="og:image"]'));
        self::assertCount(0, $head->filter('meta[name="twitter:image"]'));
        self::assertCount(0, $head->filter('meta[property="og:description"]'));
        self::assertCount(0, $head->filter('meta[property="og:site_name"]'));
        self::assertCount(0, $head->filter('link[rel="alternate"]'));
        self::assertCount(1, $head->filter('title'));
        self::assertCount(1, $head->filter('link[rel="canonical"]'));
    }

    public function testATitleWithQuotesAngleBracketsAndAmpersandsIsEscapedInTheTitleAndInEveryAttribute(): void
    {
        $head = $this->crawl($this->head(title: self::NASTY, description: self::NASTY, shareTitle: self::NASTY, shareDescription: self::NASTY, siteName: self::NASTY));

        self::assertSame(self::NASTY, $head->filter('title')->text());
        self::assertSame(self::NASTY, $head->filter('meta[name="description"]')->attr('content'));
        self::assertSame(self::NASTY, $head->filter('meta[property="og:title"]')->attr('content'));
        self::assertSame(self::NASTY, $head->filter('meta[name="twitter:title"]')->attr('content'));
        self::assertSame(self::NASTY, $head->filter('meta[property="og:description"]')->attr('content'));
        self::assertSame(self::NASTY, $head->filter('meta[property="og:site_name"]')->attr('content'));
        self::assertCount(1, $head->filter('title'), 'Nothing of the text became markup.');
        self::assertStringContainsString('<title>&quot;&lt;&#039;&amp;</title>', $this->render($this->head(title: self::NASTY)), 'Escaped in the source, not only read back by a parser that forgives.');
    }

    public function testTheStructuredDataIsOneScriptThatCannotBeClosedByItsText(): void
    {
        $head = $this->head(structuredData: ['@context' => 'https://schema.org/', '@type' => 'WebPage', 'url' => 'https://site.example/page', 'name' => '</script><b>x</b> & é/', 'description' => null]);
        $html = $this->render($head);

        self::assertSame(1, substr_count($html, '</script>'), 'Only the one that closes it.');
        $scripts = (new Crawler($html))->filter('script[type="application/ld+json"]');
        self::assertCount(1, $scripts);

        $decoded = json_decode($scripts->text('', false), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('</script><b>x</b> & é/', $decoded[0]['name']);
        self::assertStringContainsString('é/', $html, 'Unicode and slashes are written as they are.');
        self::assertStringContainsString('\\u0026', $html, 'An ampersand is escaped in the script.');
    }

    public function testTheBreadcrumbListIsInTheSameScriptWhenThereIsATrail(): void
    {
        $html = $this->render($this->head(breadcrumb: [new PageHeadCrumb('https://site.example/a', 'A'), new PageHeadCrumb('https://site.example/a/b', '</script>B')]));

        $decoded = json_decode((new Crawler($html))->filter('script[type="application/ld+json"]')->text('', false), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame('WebPage', $decoded[0]['@type']);
        self::assertSame('BreadcrumbList', $decoded[1]['@type']);
        self::assertSame('https://schema.org/', $decoded[1]['@context']);
        self::assertSame([
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'A', 'item' => 'https://site.example/a'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => '</script>B', 'item' => 'https://site.example/a/b'],
        ], $decoded[1]['itemListElement']);
    }

    public function testWithoutATrailThereIsNoBreadcrumbList(): void
    {
        $decoded = json_decode((new Crawler($this->render($this->head(breadcrumb: []))))->filter('script[type="application/ld+json"]')->text('', false), true, flags: \JSON_THROW_ON_ERROR);

        self::assertCount(1, $decoded);
        self::assertSame('WebPage', $decoded[0]['@type']);
    }

    /**
     * @return array<string, string> the hreflang of each alternate, with its address
     */
    private function alternates(Crawler $head): array
    {
        $found = [];

        foreach ($head->filter('link[rel="alternate"]') as $node) {
            self::assertInstanceOf(\DOMElement::class, $node);
            $found[$node->getAttribute('hreflang')] = $node->getAttribute('href');
        }

        return $found;
    }

    private function crawl(PageHead $head): Crawler
    {
        return (new Crawler('<html><head>'.$this->render($head).'</head><body></body></html>'))->filter('head');
    }

    private function render(PageHead $head): string
    {
        $twig = new Environment(new FilesystemLoader(\dirname(__DIR__, 4).'/templates/front/partials'));

        return $twig->render('page-head.html.twig', ['head' => $head]);
    }

    /**
     * @param list<PageHeadAlternate>|null $alternates
     * @param list<PageHeadCrumb>          $breadcrumb
     * @param array<string, mixed>|null    $structuredData
     */
    private function head(
        string $title = 'Titre de la page',
        string $description = 'Une description',
        ?string $metaRobots = 'noindex, follow',
        ?string $shareImage = 'https://site.example/a.jpg',
        string $shareTitle = 'Partage',
        string $shareDescription = 'Pour partager',
        ?string $xDefault = 'https://site.example/page',
        ?array $alternates = null,
        string $siteName = 'La boutique',
        string $canonical = 'https://site.example/page',
        array $breadcrumb = [],
        ?array $structuredData = null,
    ): PageHead {
        return new PageHead(
            pageId: 7,
            locale: 'fr_FR',
            languageCode: 'fr',
            title: $title,
            description: $description,
            metaRobots: $metaRobots,
            robotsHeader: null,
            canonical: $canonical,
            canonicalIsDefault: true,
            alternates: $alternates ?? [new PageHeadAlternate('fr_FR', 'fr-FR', 'https://site.example/page'), new PageHeadAlternate('en_US', 'en-US', 'https://site.example/en/page')],
            xDefault: $xDefault,
            shareTitle: $shareTitle,
            shareDescription: $shareDescription,
            shareImage: $shareImage,
            shareType: 'article',
            twitterCard: 'summary',
            siteName: $siteName,
            structuredData: $structuredData ?? ['@context' => 'https://schema.org/', '@type' => 'WebPage', 'url' => 'https://site.example/page', 'name' => 'Titre', 'description' => null],
            breadcrumb: $breadcrumb,
            standIn: false,
        );
    }
}

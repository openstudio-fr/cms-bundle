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

namespace OpenStudio\CmsBundle\Tests\Contract\Front;

/**
 * Where the home page of a language is linked by what points at it, on both hosts: a menu entry, the sitemap
 * (`loc` and `xhtml:link`) and a search result, in each of two languages.
 *
 * The site has two languages. The root answers in the first on every host; in the second it answers on Thelia
 * (the language of the session), not on a Symfony host with no domain per language: the home page of the second
 * is then linked at its own address, everywhere. Written as what each host answers.
 */
trait HomeLinksContract
{
    /**
     * The two languages of the site, the one the root serves first.
     *
     * @return array{0: string, 1: string}
     */
    abstract protected function languagesOfTheSite(): array;

    /** Whether the root of the site answers in the second language (Thelia: yes; a Symfony host with no domain per language: no). */
    abstract protected function rootServesTheSecondLanguage(): bool;

    /**
     * Two pages live and searchable in both languages, whose titles all hold `$token`; the first is the home page of the site.
     *
     * @return array{home: int, other: int}
     */
    abstract protected function aHomePageAndAnother(string $token): array;

    /** The address (path, no leading slash) of the page in the language, as the storage holds it. */
    abstract protected function addressOfPage(int $pageId, string $locale): string;

    /** The link of a menu entry on the page, in the language. */
    abstract protected function menuLinkOf(int $pageId, string $locale): ?string;

    /** The sitemap of the site: the whole document, or the `<url>` entries only. */
    abstract protected function sitemapOfTheSite(): string;

    /**
     * The links of the results of a search for the word, as the visitor of the language reads them.
     *
     * @return list<string>
     */
    abstract protected function searchLinksOf(string $word, string $locale): array;

    public function testAMenuEntryOnTheHomePageLinksItWhereItsLanguageIsServed(): void
    {
        $pages = $this->aHomePageAndAnother($this->token());

        foreach ($this->languagesOfTheSite() as $locale) {
            self::assertSame($this->expectedPath($pages['home'], $locale, true), $this->pathOf($this->menuLinkOf($pages['home'], $locale)), 'home, '.$locale);
            self::assertSame($this->expectedPath($pages['other'], $locale, false), $this->pathOf($this->menuLinkOf($pages['other'], $locale)), 'another page, '.$locale);
        }
    }

    public function testTheSitemapEntryOfTheHomePageIsWhereItsLanguageIsServedAndItsAlternatesAgree(): void
    {
        $pages = $this->aHomePageAndAnother($this->token());
        $entries = $this->entriesOfTheSitemap();

        foreach ([[$pages['home'], true], [$pages['other'], false]] as [$page, $isHome]) {
            $expected = [];

            foreach ($this->languagesOfTheSite() as $locale) {
                $expected[str_replace('_', '-', $locale)] = $this->expectedPath($page, $locale, $isHome);
            }

            ksort($expected);

            $found = [];

            foreach ($entries as $entry) {
                if (\in_array($entry['loc'], $expected, true)) {
                    $found[] = $entry;
                }
            }

            $label = $isHome ? 'home' : 'another page';
            $paths = array_values(array_unique($expected));
            // Languages that share one address are one entry, and not alternates of one another.
            $alternates = 1 === \count($paths) ? [] : $expected;

            foreach ($found as $entry) {
                self::assertSame($alternates, $entry['alternates'], $label.': the alternates of an entry are the addresses of the page in every language');
            }

            $locs = array_map(static fn (array $entry): string => $entry['loc'], $found);
            sort($locs);
            sort($paths);
            self::assertSame($paths, $locs, $label.': one entry per address');
        }
    }

    public function testASearchResultOnTheHomePageLinksItWhereItsLanguageIsServed(): void
    {
        $token = $this->token();
        $pages = $this->aHomePageAndAnother($token);

        foreach ($this->languagesOfTheSite() as $locale) {
            $links = array_map($this->pathOf(...), $this->searchLinksOf($token, $locale));
            $expected = [$this->expectedPath($pages['home'], $locale, true), $this->expectedPath($pages['other'], $locale, false)];
            sort($links);
            sort($expected);

            self::assertSame($expected, $links, $locale);
        }
    }

    private function token(): string
    {
        return 'zq'.bin2hex(random_bytes(4));
    }

    private function expectedPath(int $pageId, string $locale, bool $isHome): string
    {
        if ($isHome && ($locale === $this->languagesOfTheSite()[0] || $this->rootServesTheSecondLanguage())) {
            return '/';
        }

        return '/'.$this->addressOfPage($pageId, $locale);
    }

    private function pathOf(?string $link): string
    {
        self::assertNotNull($link);

        return (string) parse_url($link, \PHP_URL_PATH);
    }

    /**
     * @return list<array{loc: string, alternates: array<string, string>}> paths, not addresses
     */
    private function entriesOfTheSitemap(): array
    {
        $xml = $this->sitemapOfTheSite();

        if (!str_contains($xml, '<urlset')) {
            $xml = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'.$xml.'</urlset>';
        }

        $document = new \DOMDocument();
        self::assertTrue($document->loadXML($xml), 'The sitemap is well formed.');
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xpath->registerNamespace('x', 'http://www.w3.org/1999/xhtml');
        $entries = [];

        foreach ($xpath->query('/s:urlset/s:url') ?: [] as $url) {
            $alternates = [];

            foreach ($xpath->query('x:link', $url) ?: [] as $link) {
                \assert($link instanceof \DOMElement);
                $alternates[$link->getAttribute('hreflang')] = $this->pathOf($link->getAttribute('href'));
            }

            ksort($alternates);
            $entries[] = ['loc' => $this->pathOf($xpath->evaluate('string(s:loc)', $url)), 'alternates' => $alternates];
        }

        return $entries;
    }
}

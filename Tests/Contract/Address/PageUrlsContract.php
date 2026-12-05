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

namespace OpenStudio\CmsBundle\Tests\Contract\Address;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Locale\Language;

/**
 * The contract of the absolute addresses of pages, run with each adapter: a
 * test case of the adapter serves its site on an address, with languages that
 * may have a domain of their own, and writes addresses in the store of its
 * host.
 */
trait PageUrlsContract
{
    /**
     * The site is served on this address, in these languages, its pages
     * answering on the addresses of this store.
     *
     * @param list<Language> $languages
     */
    abstract protected function servedAt(string $siteUrl, array $languages, PageAddresses $addresses): PageUrls;

    /** The store of the host, holding no address of a page. */
    abstract protected function addresses(): PageAddresses;

    /** A new page of the host, by its id. */
    abstract protected function aPage(): int;

    public function testThePageIsReachedOnTheAddressOfTheSite(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'atelier/a-propos');

        $urls = $this->servedAt('https://atelier-lune.example', $this->languages(), $addresses);

        self::assertSame('https://atelier-lune.example/atelier/a-propos', $urls->url($page, 'fr_FR'));
    }

    public function testALanguageWithADomainOfItsOwnKeepsIt(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'a-propos');
        $addresses->write($page, 'en_US', 'about');

        $urls = $this->servedAt('https://atelier-lune.example', $this->languages(), $addresses);

        self::assertSame('https://en.atelier-lune.example/about', $urls->url($page, 'en_US'));
        self::assertSame('https://atelier-lune.example/a-propos', $urls->url($page, 'fr_FR'));
    }

    public function testAPageWithNoAddressInTheLanguageHasNoUrl(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'a-propos');

        $urls = $this->servedAt('https://atelier-lune.example', $this->languages(), $addresses);

        self::assertNull($urls->url($page, 'en_US'));
        self::assertNull($urls->url($this->aPage(), 'fr_FR'));
    }

    public function testTheUrlFollowsARename(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'contact');
        $urls = $this->servedAt('https://atelier-lune.example', $this->languages(), $addresses);
        self::assertSame('https://atelier-lune.example/contact', $urls->url($page, 'fr_FR'));

        $addresses->write($page, 'fr_FR', 'nous-ecrire');

        self::assertSame('https://atelier-lune.example/nous-ecrire', $urls->url($page, 'fr_FR'));
    }

    public function testTheUrlsOfManyPagesAreReadAtOnce(): void
    {
        $addresses = $this->addresses();
        [$first, $second, $none] = [$this->aPage(), $this->aPage(), $this->aPage()];
        $addresses->write($first, 'en_US', 'about');
        $addresses->write($second, 'en_US', 'workshop');

        $urls = $this->servedAt('https://atelier-lune.example', $this->languages(), $addresses)->urls([$first, $second, $none], 'en_US');
        ksort($urls);

        self::assertSame([$first => 'https://en.atelier-lune.example/about', $second => 'https://en.atelier-lune.example/workshop'], $urls);
    }

    public function testThePathOfAPageHoldsItsStoredAddress(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'atelier/a-propos');

        $path = $this->servedAt('https://atelier-lune.example', $this->languages(), $addresses)->path($page, 'fr_FR');

        self::assertStringEndsWith('atelier/a-propos', $path);
    }

    public function testThePathKeepsTheDomainOfTheLanguageOutAndFollowsTheLanguage(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'a-propos');
        $addresses->write($page, 'en_US', 'about');

        $urls = $this->servedAt('https://atelier-lune.example', $this->languages(), $addresses);

        self::assertStringEndsWith('about', $urls->path($page, 'en_US'));
        self::assertStringNotContainsString('en.atelier-lune.example', $urls->path($page, 'en_US'));
        self::assertStringEndsWith('a-propos', $urls->path($page, 'fr_FR'));
        self::assertStringNotContainsString('about', $urls->path($page, 'fr_FR'));
    }

    public function testThePathFollowsARename(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'contact');
        $urls = $this->servedAt('https://atelier-lune.example', $this->languages(), $addresses);
        self::assertStringEndsWith('contact', $urls->path($page, 'fr_FR'));

        $addresses->write($page, 'fr_FR', 'nous-ecrire');

        self::assertStringEndsWith('nous-ecrire', $urls->path($page, 'fr_FR'));
    }

    public function testThePathOfALanguageTheAddressIsNotWrittenInHoldsNoAddressOfAnother(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'a-propos');

        $path = $this->servedAt('https://atelier-lune.example', $this->languages(), $addresses)->path($page, 'en_US');

        self::assertStringNotContainsString('a-propos', $path);
    }

    /**
     * French on the address of the site, English on a domain of its own.
     *
     * @return list<Language>
     */
    private function languages(): array
    {
        return [
            new Language('fr_FR', 'fr', 'Français'),
            new Language('en_US', 'en', 'English', 'https://en.atelier-lune.example'),
        ];
    }
}

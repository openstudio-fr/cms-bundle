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

use OpenStudio\CmsBundle\Settings\CmsSettings;

/**
 * The home page of a language and the language switcher, on both hosts, over the pages and the settings of
 * `PageServingContract` (the two traits are played by the same test: the pages are written the same way).
 *
 * The site is French, then English. The root answers in French on every host; on Thelia it answers in
 * English too (the language of the session), on a Symfony host with no domain per language it does not:
 * the home page of English is then read on its own address, and everything that points at it says so.
 */
trait HomeAndSwitcherContract
{
    /** Whether the root of the site answers in English for a visitor of the address of a page (Thelia: yes; a Symfony host with no domain per language: no). */
    abstract protected function rootServesEnglish(): bool;

    /**
     * The switcher as a template gets it (`cms_page_alternates()`) while the page is being served and the visitor reads `$visitor`;
     * null for a request that is not a page.
     *
     * @return list<array{locale: string, code: string, title: string, url: string, current: bool}>
     */
    abstract protected function alternatesOf(?int $pageId, string $visitor): array;

    public function testTheHomePageOfALanguageIsOnTheRootWhereTheRootServesItAndOnItsOwnAddressElsewhere(): void
    {
        $home = $this->aPage(['fr_FR' => 'Accueil', 'en_US' => 'Welcome']);
        $this->settingStore()->set(CmsSettings::HOME_PAGE, (string) $home);

        $french = $this->visit('GET', '/'.$this->addresses[$home]['fr_FR']);
        self::assertSame(301, $french->getStatusCode(), 'The root serves French: the address leaves for it.');

        $english = $this->visit('GET', '/'.$this->addresses[$home]['en_US']);

        if ($this->rootServesEnglish()) {
            self::assertSame(301, $english->getStatusCode());
            self::assertSame('/', $this->pathOf($english));

            return;
        }

        self::assertSame(200, $english->getStatusCode(), 'The root does not serve English: its home page stays where it is.');
        self::assertStringContainsString($this->text($home, 'en_US'), (string) $english->getContent());
        self::assertStringNotContainsString($this->text($home, 'fr_FR'), (string) $english->getContent());
        self::assertMatchesRegularExpression('#<link rel="canonical" href="[^"]*/'.preg_quote($this->addresses[$home]['en_US'], '#').'">#', (string) $english->getContent(), 'Its canonical is the address it answers on.');
        self::assertMatchesRegularExpression('#<link rel="alternate" hreflang="en-US" href="[^"]*/'.preg_quote($this->addresses[$home]['en_US'], '#').'">#', (string) $english->getContent());
        self::assertMatchesRegularExpression('#<link rel="alternate" hreflang="fr-FR" href="[^"/]*//[^"/]+/">#', (string) $english->getContent(), 'French is on the root.');
    }

    public function testTheSwitcherOffersEachLanguageThePageIsLiveInAtItsOwnAddressAndFlagsTheCurrentOne(): void
    {
        $first = $this->aPage(['fr_FR' => 'Alpha', 'en_US' => 'Alpha anglais']);
        $second = $this->aPage(['fr_FR' => 'Bravo', 'en_US' => 'Bravo anglais']);

        $inFrench = $this->byLocale($this->alternatesOf($first, 'fr_FR'));
        $inEnglish = $this->byLocale($this->alternatesOf($first, 'en_US'));
        $other = $this->byLocale($this->alternatesOf($second, 'fr_FR'));

        self::assertSame(['en_US', 'fr_FR'], array_keys($inFrench));
        self::assertTrue($inFrench['fr_FR']['current']);
        self::assertFalse($inFrench['en_US']['current']);
        self::assertTrue($inEnglish['en_US']['current']);
        self::assertFalse($inEnglish['fr_FR']['current']);
        self::assertSame('fr', $inFrench['fr_FR']['code']);
        self::assertSame($inFrench['en_US']['url'], $inEnglish['en_US']['url']);

        foreach (['fr_FR', 'en_US'] as $locale) {
            self::assertStringEndsWith('/'.$this->addresses[$first][$locale], $inFrench[$locale]['url']);
            self::assertStringEndsWith('/'.$this->addresses[$second][$locale], $other[$locale]['url'], 'Its own, not the one of the other page.');
        }
    }

    public function testTheSwitcherLeavesOutALanguageThePageIsNotLiveIn(): void
    {
        $onlyFrench = $this->aPage(['fr_FR' => 'Seulement français', 'en_US' => 'Hidden'], published: ['fr_FR']);
        $draft = $this->aPage(['fr_FR' => 'Brouillon', 'en_US' => 'Draft'], published: []);

        self::assertSame(['fr_FR'], array_keys($this->byLocale($this->alternatesOf($onlyFrench, 'fr_FR'))));
        self::assertSame(['fr_FR'], array_keys($this->byLocale($this->alternatesOf($onlyFrench, 'en_US'))), 'Whoever asks.');
        self::assertSame([], $this->alternatesOf($draft, 'fr_FR'));
    }

    public function testTheSwitcherGivesTheHomePageOnTheRootWhereTheRootServesItAndOnItsOwnAddressElsewhere(): void
    {
        $home = $this->aPage(['fr_FR' => 'Accueil', 'en_US' => 'Welcome']);
        $this->aPage(['fr_FR' => 'Autre', 'en_US' => 'Other']);
        $this->settingStore()->set(CmsSettings::HOME_PAGE, (string) $home);

        $alternates = $this->byLocale($this->alternatesOf($home, 'fr_FR'));

        self::assertSame('/', (string) parse_url($alternates['fr_FR']['url'], \PHP_URL_PATH));

        if ($this->rootServesEnglish()) {
            self::assertSame('/', (string) parse_url($alternates['en_US']['url'], \PHP_URL_PATH));
        } else {
            self::assertSame('/'.$this->addresses[$home]['en_US'], (string) parse_url($alternates['en_US']['url'], \PHP_URL_PATH));
        }
    }

    /**
     * @param list<array{locale: string, code: string, title: string, url: string, current: bool}> $alternates
     *
     * @return array<string, array{locale: string, code: string, title: string, url: string, current: bool}>
     */
    private function byLocale(array $alternates): array
    {
        $byLocale = [];

        foreach ($alternates as $alternate) {
            $byLocale[$alternate['locale']] = $alternate;
        }

        ksort($byLocale);

        return $byLocale;
    }
}

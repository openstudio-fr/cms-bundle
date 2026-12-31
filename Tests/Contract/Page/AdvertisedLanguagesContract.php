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

namespace OpenStudio\CmsBundle\Tests\Contract\Page;

use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Page\AdvertisedLanguages;

/**
 * The rule of what a crawler is told of, written once: a language offered and
 * shown, and a page not marked noindex in it. A test case sets the languages
 * and the pages of its host as given.
 */
trait AdvertisedLanguagesContract
{
    /**
     * The rule over a host with these languages, in this order, and the pages stored by `storePage()`.
     *
     * @param list<Language> $languages
     */
    abstract protected function ruleFor(array $languages): AdvertisedLanguages;

    abstract protected function storePage(): int;

    /**
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storeTexts(int $pageId, string $locale, array $columns): void;

    public function testOnlyTheLanguagesOfferedAndShownAreAdvertisedInTheOrderOfTheSite(): void
    {
        self::assertSame(['fr_FR', 'en_US'], $this->ruleFor($this->site())->locales());
    }

    public function testALanguageNotVisibleOrNotOfferedOrUnknownIsNeverAdvertisedForAPage(): void
    {
        $rule = $this->ruleFor($this->site());
        $page = $this->storePage();

        foreach (['fr_FR', 'it_IT', 'de_DE', 'en_US'] as $locale) {
            $this->storeTexts($page, $locale, ['title' => 'T '.$locale]);
        }

        self::assertTrue($rule->isAdvertised($page, 'fr_FR'));
        self::assertTrue($rule->isAdvertised($page, 'en_US'));
        self::assertFalse($rule->isAdvertised($page, 'it_IT'), 'Offered and not shown.');
        self::assertFalse($rule->isAdvertised($page, 'de_DE'), 'Not offered.');
        self::assertFalse($rule->isAdvertised($page, 'xx_XX'), 'Unknown.');
    }

    public function testALanguageWhereThePageIsNoindexIsLeftOutAndTheOtherPagesKeepIt(): void
    {
        $rule = $this->ruleFor($this->site());
        $quiet = $this->storePage();
        $other = $this->storePage();

        foreach ([$quiet, $other] as $page) {
            $this->storeTexts($page, 'fr_FR', ['title' => 'T']);
        }

        $this->storeTexts($quiet, 'en_US', ['title' => 'T', 'noindex' => 1]);
        $this->storeTexts($other, 'en_US', ['title' => 'T', 'noindex' => 0]);

        self::assertFalse($rule->isAdvertised($quiet, 'en_US'));
        self::assertTrue($rule->isAdvertised($quiet, 'fr_FR'), 'Only that language of the page.');
        self::assertTrue($rule->isAdvertised($other, 'en_US'), 'Only that page.');
    }

    public function testAPageWithoutTextsInAShownLanguageIsNotNoindex(): void
    {
        self::assertTrue($this->ruleFor($this->site())->isAdvertised($this->storePage(), 'fr_FR'));
    }

    public function testLanguagesWithAnAddressOfTheirOwnAreAllKept(): void
    {
        $addresses = ['en_US' => 'https://site.example/home', 'fr_FR' => 'https://site.example/accueil'];

        self::assertSame($addresses, $this->ruleFor($this->site())->oneLanguagePerAddress($addresses));
        self::assertSame(['en_US' => 'https://site.example/'], $this->ruleFor($this->site())->oneLanguagePerAddress(['en_US' => 'https://site.example/']), 'A page in one language.');
        self::assertSame([], $this->ruleFor($this->site())->oneLanguagePerAddress([]));
    }

    public function testNoLanguageIsKeptWhenAllShareOneAddress(): void
    {
        self::assertSame([], $this->ruleFor($this->site())->oneLanguagePerAddress(['fr_FR' => 'https://site.example/', 'en_US' => 'https://site.example/']));
    }

    public function testASharedAddressGoesToTheFirstLanguageOfTheSiteAndTheOrderGivenIsKept(): void
    {
        $site = [new Language('fr_FR', 'fr', 'Français'), new Language('es_ES', 'es', 'Español'), new Language('de_DE', 'de', 'Deutsch'), new Language('en_US', 'en', 'English')];
        $rule = $this->ruleFor($site);

        self::assertSame(
            ['en_US' => 'https://site.example/home', 'fr_FR' => 'https://site.example/'],
            $rule->oneLanguagePerAddress(['de_DE' => 'https://site.example/', 'en_US' => 'https://site.example/home', 'es_ES' => 'https://site.example/', 'fr_FR' => 'https://site.example/']),
        );
        self::assertSame(
            ['en_US' => 'https://site.example/home', 'es_ES' => 'https://site.example/'],
            $rule->oneLanguagePerAddress(['de_DE' => 'https://site.example/', 'en_US' => 'https://site.example/home', 'es_ES' => 'https://site.example/']),
            'The default language is not there: the next one of the site.',
        );
    }

    /**
     * French, Italian shown to nobody, German switched off, English.
     *
     * @return list<Language>
     */
    private function site(): array
    {
        return [
            new Language('fr_FR', 'fr', 'Français'),
            new Language('it_IT', 'it', 'Italiano', visible: false),
            new Language('de_DE', 'de', 'Deutsch', active: false),
            new Language('en_US', 'en', 'English'),
        ];
    }
}

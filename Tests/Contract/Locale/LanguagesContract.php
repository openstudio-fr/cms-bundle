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

namespace OpenStudio\CmsBundle\Tests\Contract\Locale;

use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * The contract of the languages port, written once and run with each
 * adapter: a test case of the adapter sets the languages of its host as given,
 * makes the request of a visitor, and the requests of a screen that asks for a
 * language to edit, as its host does.
 */
trait LanguagesContract
{
    /**
     * The host has these languages and no other, in this order; the first one
     * is its default.
     *
     * @param list<Language> $languages
     */
    abstract protected function languagesWith(array $languages): Languages;

    /**
     * The current request is a visitor's, reading this language; null leaves
     * no request at all, as in a command.
     */
    abstract protected function visitIn(?string $locale): void;

    /** The session of an administrator, empty. */
    abstract protected function newSession(): SessionInterface;

    /**
     * A request to a screen, in this session, that asks to edit the language
     * of this locale the way the screens of the host do; null asks none.
     */
    abstract protected function askingToEdit(?string $locale, SessionInterface $session): Request;

    public function testOnlyTheOfferedLanguagesAreListedInTheOrderOfTheSite(): void
    {
        $languages = $this->languagesWith($this->site());

        self::assertSame(['fr_FR', 'it_IT', 'en_US'], $this->locales($languages->active()));
    }

    public function testTheRootOfTheSiteServesTheDefaultLanguage(): void
    {
        $languages = $this->languagesWith([new Language('fr_FR', 'fr', 'Français'), new Language('en_US', 'en', 'English')]);

        self::assertTrue($languages->rootServes($languages->default()->locale));
    }

    public function testTheFirstLanguageOfTheSiteIsItsDefault(): void
    {
        self::assertSame('fr_FR', $this->languagesWith($this->site())->default()->locale);
    }

    public function testALanguageSwitchedOffIsFoundAndSaysSo(): void
    {
        $languages = $this->languagesWith($this->site());

        $german = $languages->find('de_DE');

        self::assertInstanceOf(Language::class, $german);
        self::assertFalse($german->active, 'Found, so that a locale sent for it is told apart from an unknown one.');
        self::assertTrue($languages->find('it_IT')?->active);
    }

    public function testALanguageOfferedAndNotVisibleIsListedFoundAndSaysItIsNotShown(): void
    {
        $languages = $this->languagesWith([
            new Language('fr_FR', 'fr', 'Français'),
            new Language('it_IT', 'it', 'Italiano', visible: false),
            new Language('en_US', 'en', 'English'),
            new Language('de_DE', 'de', 'Deutsch', active: false, visible: false),
        ]);

        self::assertSame(['fr_FR', 'it_IT', 'en_US'], $this->locales($languages->active()), 'Offered, so listed, shown or not.');

        $italian = $languages->find('it_IT');
        self::assertInstanceOf(Language::class, $italian);
        self::assertTrue($italian->active);
        self::assertFalse($italian->visible);
        self::assertTrue($languages->find('fr_FR')?->visible, 'A language is shown unless the site says otherwise.');
        self::assertTrue($languages->find('en_US')?->visible);
        self::assertFalse($languages->find('de_DE')?->visible);
    }

    public function testALocaleTheSiteDoesNotHaveIsNotFound(): void
    {
        self::assertNull($this->languagesWith($this->site())->find('xx_XX'));
    }

    public function testALanguageGivesItsCodeItsTitleAndItsOwnDomain(): void
    {
        $languages = $this->languagesWith([
            new Language('fr_FR', 'fr', 'Français'),
            new Language('en_US', 'en', 'English', 'https://en.atelier-lune.example'),
        ]);

        $english = $languages->find('en_US');
        self::assertSame(['en', 'English', 'https://en.atelier-lune.example'], [$english?->code, $english?->title, $english?->domain]);

        $french = $languages->find('fr_FR');
        self::assertSame(['fr', 'Français'], [$french?->code, $french?->title]);
        self::assertNull($french?->domain, 'A language served on the address of the site has no domain of its own.');
    }

    public function testOutsideARequestTheVisitorReadsTheDefaultLanguage(): void
    {
        $languages = $this->languagesWith($this->site());
        $this->visitIn(null);

        self::assertSame('fr_FR', $languages->visitor()->locale);
    }

    public function testTheVisitorReadsTheLanguageOfTheRequest(): void
    {
        $languages = $this->languagesWith($this->site());
        $this->visitIn('it_IT');

        self::assertSame('it_IT', $languages->visitor()->locale);
    }

    public function testTheLanguageAskedForEditingIsKeptForTheScreensThatFollow(): void
    {
        $languages = $this->languagesWith($this->site());
        $session = $this->newSession();

        self::assertSame('en_US', $languages->edited($this->askingToEdit('en_US', $session))->locale);
        self::assertSame('en_US', $languages->edited($this->askingToEdit(null, $session))->locale, 'The next screen edits it too.');
    }

    public function testALanguageSwitchedOffOrUnknownIsNeverEdited(): void
    {
        $languages = $this->languagesWith($this->site());
        $session = $this->newSession();
        $languages->edited($this->askingToEdit('it_IT', $session));

        self::assertSame('it_IT', $languages->edited($this->askingToEdit('de_DE', $session))->locale, 'Switched off: the kept language stays.');
        self::assertSame('it_IT', $languages->edited($this->askingToEdit('xx_XX', $session))->locale, 'Unknown: the kept language stays.');
    }

    public function testWithNothingKeptTheDefaultLanguageIsEdited(): void
    {
        $languages = $this->languagesWith($this->site());

        self::assertSame('fr_FR', $languages->edited($this->askingToEdit(null, $this->newSession()))->locale);
    }

    public function testAKeptLanguageSwitchedOffSinceGivesWayToTheFirstOffered(): void
    {
        $session = $this->newSession();
        $this->languagesWith($this->site())->edited($this->askingToEdit('en_US', $session));

        $languages = $this->languagesWith([
            new Language('fr_FR', 'fr', 'Français'),
            new Language('it_IT', 'it', 'Italiano'),
            new Language('en_US', 'en', 'English', active: false),
        ]);

        self::assertSame('fr_FR', $languages->edited($this->askingToEdit(null, $session))->locale);
    }

    /**
     * A site in French by default, then Italian and English, with German switched off between them.
     *
     * @return list<Language>
     */
    private function site(): array
    {
        return [
            new Language('fr_FR', 'fr', 'Français'),
            new Language('it_IT', 'it', 'Italiano'),
            new Language('de_DE', 'de', 'Deutsch', active: false),
            new Language('en_US', 'en', 'English'),
        ];
    }

    /**
     * @param list<Language> $languages
     *
     * @return list<string>
     */
    private function locales(array $languages): array
    {
        return array_map(static fn (Language $language): string => $language->locale, $languages);
    }
}

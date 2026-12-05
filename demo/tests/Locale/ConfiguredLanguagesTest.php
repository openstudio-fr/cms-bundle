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

namespace App\Tests\Locale;

use OpenStudio\CmsBundle\Locale\EditedLocale;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Symfony\Locale\ConfiguredLanguages;
use OpenStudio\CmsBundle\Symfony\Settings\SiteConfiguration;
use OpenStudio\CmsBundle\Tests\Contract\Locale\LanguagesContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * The languages of a Symfony application: they come from its configuration,
 * given to SymfonyServices::configure(); the visitor reads the locale of the
 * request.
 */
final class ConfiguredLanguagesTest extends KernelTestCase
{
    use LanguagesContract;

    private RequestStack $requests;

    protected function setUp(): void
    {
        $this->requests = new RequestStack();
    }

    public function testTheApplicationGivesItsLanguagesThroughTheContainer(): void
    {
        $languages = self::getContainer()->get('test.'.Languages::class);
        self::assertInstanceOf(Languages::class, $languages);

        // As src/Kernel.php configures them.
        self::assertSame('fr_FR', $languages->default()->locale);
        self::assertSame(['fr_FR', 'en_US'], array_map(static fn (Language $language): string => $language->locale, $languages->active()));
    }

    public function testTheRootServesTheDefaultLanguageAndTheLanguageWhoseDomainIsTheHost(): void
    {
        $languages = $this->languagesWith([
            new Language('fr_FR', 'fr', 'Français'),
            new Language('en_US', 'en', 'English'),
            new Language('de_DE', 'de', 'Deutsch', 'https://de.example'),
            new Language('es_ES', 'es', 'Español', 'https://es.example', active: false),
        ]);

        $this->requests->push(Request::create('https://fr.example/'));
        self::assertTrue($languages->rootServes('fr_FR'), 'The default language.');
        self::assertFalse($languages->rootServes('en_US'), 'Neither the default nor on a domain: its home page has its own address.');
        self::assertFalse($languages->rootServes('de_DE'), 'The domain of German is not the host asked for.');
        self::assertFalse($languages->rootServes('es_ES'));
        self::assertFalse($languages->rootServes('it_IT'), 'A language the site does not have.');
        $this->requests->pop();

        $this->requests->push(Request::create('https://de.example/'));
        self::assertTrue($languages->rootServes('de_DE'), 'The root of its own domain.');
        self::assertFalse($languages->rootServes('en_US'));
        $this->requests->pop();

        $this->requests->push(Request::create('https://es.example/'));
        self::assertFalse($languages->rootServes('es_ES'), 'A language taken offline serves nothing.');
    }

    public function testTheRootServesOnlyTheDefaultLanguageOutsideARequest(): void
    {
        $languages = $this->languagesWith([new Language('fr_FR', 'fr', 'Français'), new Language('de_DE', 'de', 'Deutsch', 'https://de.example')]);

        self::assertTrue($languages->rootServes('fr_FR'));
        self::assertFalse($languages->rootServes('de_DE'));
    }

    public function testARequestInTheCodeOfALanguageReadsIt(): void
    {
        $languages = $this->languagesWith([new Language('fr_FR', 'fr', 'Français'), new Language('en_US', 'en', 'English')]);
        $request = Request::create('/');
        $request->setLocale('en');
        // What a router does: the attribute is the only way to tell it from a locale nobody set.
        $request->attributes->set('_locale', 'en');
        $this->requests->push($request);

        self::assertSame('en_US', $languages->visitor()->locale, 'A router that sets `en` rather than `en_US`.');
    }

    public function testTheLocaleOfThePageFoundComesFirst(): void
    {
        $languages = $this->languagesWith($this->twoLanguages());
        $request = Request::create('/');
        $request->setLocale('en_US');
        $request->attributes->set('_locale', 'en_US');
        $request->attributes->set('_cms_locale', 'fr_FR');
        $this->requests->push($request);

        self::assertSame('fr_FR', $languages->visitor()->locale);
    }

    public function testARequestWhoseLocaleIsTheDefaultOneAndNobodyGaveReadsTheDefaultLanguageOfTheSite(): void
    {
        $languages = $this->languagesWith($this->twoLanguages());
        $request = Request::create('/');
        self::assertSame('en', $request->getLocale());
        $this->requests->push($request);

        self::assertSame('fr_FR', $languages->visitor()->locale, 'The root: `en` is the default of the framework, which matches en_US by its code.');
    }

    public function testTheHostOfTheRequestPicksTheLanguageThatHasItsDomain(): void
    {
        $languages = $this->languagesWith([new Language('fr_FR', 'fr', 'Français'), new Language('en_US', 'en', 'English', 'https://en.atelier.example')]);
        $this->requests->push(Request::create('https://en.atelier.example/'));
        self::assertSame('en_US', $languages->visitor()->locale);

        $this->requests->pop();
        $this->requests->push(Request::create('https://www.atelier.example/'));
        self::assertSame('fr_FR', $languages->visitor()->locale);
    }

    public function testALocaleGivenBeatsTheDomain(): void
    {
        $languages = $this->languagesWith([new Language('fr_FR', 'fr', 'Français'), new Language('en_US', 'en', 'English', 'https://en.atelier.example')]);
        $request = Request::create('https://en.atelier.example/');
        $request->attributes->set('_locale', 'fr_FR');
        $this->requests->push($request);

        self::assertSame('fr_FR', $languages->visitor()->locale);
    }

    /** @return list<Language> */
    private function twoLanguages(): array
    {
        return [new Language('fr_FR', 'fr', 'Français'), new Language('en_US', 'en', 'English')];
    }

    public function testARequestInALanguageTheSiteDoesNotOfferReadsTheDefault(): void
    {
        $languages = $this->languagesWith([new Language('fr_FR', 'fr', 'Français'), new Language('de_DE', 'de', 'Deutsch', active: false)]);
        $this->visitIn('de_DE');

        self::assertSame('fr_FR', $languages->visitor()->locale);
    }

    public function testASiteWithoutAnOfferedDefaultIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SiteConfiguration(languages: [['locale' => 'fr_FR', 'active' => false], ['locale' => 'en_US']]);
    }

    protected function languagesWith(array $languages): Languages
    {
        $configured = [];

        foreach ($languages as $language) {
            $configured[] = ['locale' => $language->locale, 'code' => $language->code, 'title' => $language->title, 'domain' => $language->domain, 'active' => $language->active, 'visible' => $language->visible];
        }

        return new ConfiguredLanguages(new SiteConfiguration(languages: $configured), $this->requests);
    }

    protected function visitIn(?string $locale): void
    {
        while (null !== $this->requests->pop()) {
            // Down to no request at all.
        }

        if (null !== $locale) {
            $request = Request::create('/');
            $request->setLocale($locale);
            $this->requests->push($request);
        }
    }

    protected function newSession(): SessionInterface
    {
        return new Session(new MockArraySessionStorage());
    }

    protected function askingToEdit(?string $locale, SessionInterface $session): Request
    {
        $request = Request::create('/admin/cms', 'GET', null === $locale ? [] : [EditedLocale::PARAMETER => $locale]);
        $request->setSession($session);

        return $request;
    }
}

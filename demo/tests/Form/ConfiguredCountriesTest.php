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

namespace App\Tests\Form;

use OpenStudio\CmsBundle\Form\Countries;
use OpenStudio\CmsBundle\Form\CountryChoices;
use OpenStudio\CmsBundle\Symfony\Form\ConfiguredCountries;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use OpenStudio\CmsBundle\Tests\Contract\Form\CountriesContract;

/**
 * The countries of a Symfony host: the codes of the parameter when it is set,
 * else every country of intl; each named by intl in the language asked.
 */
final class ConfiguredCountriesTest extends TestCase
{
    use CountriesContract;

    protected function countries(): Countries
    {
        return new ConfiguredCountries(new ParameterBag());
    }

    protected function setUp(): void
    {
        if (!class_exists(\Locale::class) || !class_exists(\ResourceBundle::class)) {
            self::markTestSkipped('The intl extension names the countries.');
        }
    }

    public function testTheListOfTheParameterIsTheOneOffered(): void
    {
        $countries = new ConfiguredCountries(new ParameterBag([SymfonyServices::COUNTRIES => ['de', 'ES']]));

        self::assertSame(['Germany', 'Spain'], $countries->names('en_US'));
        self::assertSame(['Allemagne', 'Espagne'], $countries->names('fr_FR'));
    }

    public function testAnEmptyListOfTheParameterOffersNoCountry(): void
    {
        self::assertSame([], (new ConfiguredCountries(new ParameterBag([SymfonyServices::COUNTRIES => []])))->names('en_US'));
    }

    public function testACodeIntlCannotNameIsLeftOutOfTheList(): void
    {
        $countries = new ConfiguredCountries(new ParameterBag([SymfonyServices::COUNTRIES => ['FR', 'XY', 'DE', 'ZZ', '']]));

        self::assertSame(['France', 'Germany'], $countries->names('en_US'));
    }

    public function testWithoutTheParameterEveryCountryOfIntlIsOffered(): void
    {
        $names = $this->countries()->names('en_US');
        $codes = ConfiguredCountries::defaultCodes();

        self::assertGreaterThan(240, \count($codes));
        self::assertCount(\count($codes), array_unique($codes));

        foreach (['FR', 'DE', 'ES', 'US', 'JP', 'XK', 'TW', 'AX'] as $code) {
            self::assertContains($code, $codes);
        }

        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/^[A-Z]{2}$/', $code, 'The regions of three digits (the continents) are no country.');
        }

        self::assertContains('CQ', $codes, 'Sark is in the English list only: the list does not follow the language asked.');
        self::assertContains('Taiwan', $names);
        self::assertContains('Kosovo', $names);
        self::assertContains('France', $names);
    }

    public function testWhatIsNotACountryIsNotOffered(): void
    {
        $codes = ConfiguredCountries::defaultCodes();

        // The control: intl does name each of them, so that only the list leaves them out.
        foreach (ConfiguredCountries::NOT_COUNTRIES as $code) {
            self::assertNotContains($code, $codes);
        }

        self::assertSame('European Union', CountryChoices::regionName('EU', 'en_US'));
        self::assertNotContains('European Union', $this->countries()->names('en_US'));
        self::assertNotContains('United Nations', $this->countries()->names('en_US'));
        self::assertNotContains('Canary Islands', $this->countries()->names('en_US'));
        self::assertSame(13, \count(ConfiguredCountries::NOT_COUNTRIES));
    }
}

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

namespace OpenStudio\CmsBundle\Tests\Contract\Form;

use OpenStudio\CmsBundle\Form\Countries;

/**
 * The contract of the countries a form offers, written once and run with each
 * adapter and the double: the names the host gives, in the language asked,
 * raw. The host the test builds offers at least Germany, Spain and France.
 *
 * Sorting and dropping a name met twice are not asked of an adapter
 * (`CountryChoices` does both).
 */
trait CountriesContract
{
    abstract protected function countries(): Countries;

    public function testTheCountriesAreNamedInTheLanguageAsked(): void
    {
        $english = $this->countries()->names('en_US');
        $french = $this->countries()->names('fr_FR');

        foreach (['Germany', 'Spain'] as $name) {
            self::assertContains($name, $english);
            self::assertNotContains($name, $french);
        }

        foreach (['Allemagne', 'Espagne'] as $name) {
            self::assertContains($name, $french);
            self::assertNotContains($name, $english);
        }
    }

    public function testTheAnswerIsAListOfNamesAndNoNameIsEmpty(): void
    {
        foreach (['en_US', 'fr_FR'] as $locale) {
            $names = $this->countries()->names($locale);

            self::assertNotSame([], $names, $locale);
            self::assertSame(range(0, \count($names) - 1), array_keys($names), $locale);

            foreach ($names as $name) {
                self::assertNotSame('', trim($name), $locale);
            }
        }
    }
}

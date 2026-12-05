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

namespace OpenStudio\CmsBundle\Tests\Unit\Form;

use OpenStudio\CmsBundle\Form\Countries;
use OpenStudio\CmsBundle\Tests\Contract\Form\CountriesContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryCountries;
use PHPUnit\Framework\TestCase;

/**
 * The double of the countries answers the contract, and keeps what it was given.
 */
final class InMemoryCountriesTest extends TestCase
{
    use CountriesContract;

    protected function countries(): Countries
    {
        return new InMemoryCountries([
            'en_US' => ['Germany', 'Spain', 'France'],
            'fr_FR' => ['Allemagne', 'Espagne', 'France'],
        ]);
    }

    public function testALanguageTheDoubleWasNotGivenHasNoCountry(): void
    {
        self::assertSame([], $this->countries()->names('it_IT'));
    }
}

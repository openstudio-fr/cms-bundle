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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Form\Countries;

/**
 * The countries of a host held in memory: the names of each country by
 * locale, for the unit tests of the code that reads them.
 */
final readonly class InMemoryCountries implements Countries
{
    /**
     * @param array<string, list<string>> $namesByLocale
     */
    public function __construct(
        private array $namesByLocale = [],
    ) {
    }

    public function names(string $locale): array
    {
        return $this->namesByLocale[$locale] ?? [];
    }
}

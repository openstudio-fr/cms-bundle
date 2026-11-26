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

namespace OpenStudio\CmsBundle\Form;

/**
 * The countries a form offers to a visitor, named in one language: what the
 * host knows of them (the shop on Thelia, a configured list on Symfony).
 *
 * The answer is raw: the names the host gives, in no order, a name twice if
 * two countries bear it. Sorting the way the language reads and dropping a
 * name met twice are the business of `CountryChoices`.
 */
interface Countries
{
    /**
     * The name of each country offered, in the language of the locale; never an
     * empty name (a country the host cannot name in that language is left out).
     *
     * @return list<string>
     */
    public function names(string $locale): array;
}

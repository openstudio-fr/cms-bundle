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
 * The answers of a country field: the countries the host offers, named in one
 * language, each name once, sorted the way a reader of that language expects.
 */
final readonly class CountryChoices
{
    public function __construct(
        private Countries $countries,
    ) {
    }

    /**
     * @return list<string>
     */
    public function forLocale(string $locale): array
    {
        return self::sorted(array_values(array_unique($this->countries->names($locale))), $locale);
    }

    public static function regionName(string $isoCode, string $locale): string
    {
        $code = strtoupper($isoCode);

        if (2 !== \strlen($code) || 'ZZ' === $code || !class_exists(\Locale::class)) {
            return '';
        }

        $name = \Locale::getDisplayRegion('-'.$code, $locale);

        // For a code it does not know, intl gives the code back; ZZ, above, is
        // the one it names "Unknown Region".
        if ($code === $name) {
            return '';
        }

        return $name;
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    public static function sorted(array $names, string $locale): array
    {
        $collator = class_exists(\Collator::class) ? \Collator::create($locale) : null;

        if ($collator instanceof \Collator) {
            $collator->sort($names);

            return array_values($names);
        }

        sort($names, \SORT_STRING | \SORT_FLAG_CASE);

        return $names;
    }
}

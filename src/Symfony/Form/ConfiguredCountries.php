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

namespace OpenStudio\CmsBundle\Symfony\Form;

use OpenStudio\CmsBundle\Form\Countries;
use OpenStudio\CmsBundle\Form\CountryChoices;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/**
 * The countries of a Symfony host: the ISO 3166-1 alpha-2 codes of the
 * parameter `openstudio_cms.countries`, each named by intl in the language
 * asked; a code intl cannot name is left out.
 *
 * Without the parameter, every region of intl that is a country: the two-letter
 * codes of its English region list, less the ones that are not countries
 * (Ascension Island, Clipperton Island, Diego Garcia, Ceuta and Melilla, the
 * European Union, the Eurozone, the Canary Islands, Outlying Oceania, Tristan
 * da Cunha, the United Nations, the two pseudo-locales and the unknown region).
 * The list is read from English so that it does not change with the language
 * asked. Without the intl extension, it is empty.
 */
final readonly class ConfiguredCountries implements Countries
{
    /** The two-letter codes of intl that name no country. */
    public const array NOT_COUNTRIES = ['AC', 'CP', 'DG', 'EA', 'EU', 'EZ', 'IC', 'QO', 'TA', 'UN', 'XA', 'XB', 'ZZ'];

    /** @var list<string> */
    private array $codes;

    public function __construct(ParameterBagInterface $parameters)
    {
        $configured = $parameters->has(SymfonyServices::COUNTRIES) ? $parameters->get(SymfonyServices::COUNTRIES) : null;

        $this->codes = \is_array($configured)
            ? array_values(array_map(static fn (mixed $code): string => strtoupper((string) $code), $configured))
            : self::defaultCodes();
    }

    public function names(string $locale): array
    {
        $names = [];

        foreach ($this->codes as $code) {
            $name = CountryChoices::regionName($code, $locale);

            if ('' !== $name) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    public static function defaultCodes(): array
    {
        if (!class_exists(\ResourceBundle::class)) {
            return [];
        }

        $regions = \ResourceBundle::create('en', 'ICUDATA-region');
        $countries = $regions?->get('Countries');

        if (!$countries instanceof \ResourceBundle) {
            return [];
        }

        $codes = [];

        foreach ($countries as $code => $name) {
            $code = (string) $code;

            if (2 === \strlen($code) && !\in_array($code, self::NOT_COUNTRIES, true)) {
                $codes[] = $code;
            }
        }

        return $codes;
    }
}

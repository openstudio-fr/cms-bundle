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

namespace OpenStudio\CmsBundle\Zone\Admin;

use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Zone\HeaderZone;

/**
 * What the content screen says when it writes the header zone: where it is
 * drawn, in which languages it is online, and what a module of the host that
 * draws in the same place has to say about it.
 */
final readonly class ZoneScreenNotes
{
    public function __construct(
        private Languages $languages,
        private AdminControllerSupport $support,
        private HeaderZone $zones,
        private CompetingHeaderNotice $competing,
    ) {
    }

    /**
     * @return list<string>
     */
    public function for(int $zoneId): array
    {
        $notes = [
            $this->support->translate('This is the header zone: what is published here is drawn under the header of every page of the site, the shop included. Any section can go in it; a section of highlights is the usual one.'),
        ];

        $locales = $this->zones->publishedLocales($zoneId);
        $notes[] = [] === $locales
            ? $this->support->translate('The zone is online in no language: nothing is drawn.')
            : $this->support->translate('The zone is online in: %languages%. A language without a published zone draws nothing.', ['%languages%' => implode(', ', $this->languageNames($locales))]);

        $competing = $this->competing->note();

        if (null !== $competing) {
            $notes[] = $competing;
        }

        return $notes;
    }

    /**
     * The name the shop gives each language (`lang.title`), in the order of
     * the locales; a locale with no language left keeps its code.
     *
     * @param list<string> $locales
     *
     * @return list<string>
     */
    private function languageNames(array $locales): array
    {
        $names = [];

        foreach ($locales as $locale) {
            $names[$locale] = $this->languages->find($locale)->title ?? '';
        }

        return array_map(static fn (string $locale): string => '' !== ($names[$locale] ?? '') ? $names[$locale] : $locale, $locales);
    }
}

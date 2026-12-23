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

namespace OpenStudio\CmsBundle\Generation;

use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Settings\HostValues;

/**
 * What the model is told about the site it writes for: its name, what it
 * says about itself, the language of the page and the currency of the shop.
 * Read at every call: these are settings, and a renamed shop is renamed in
 * the next page.
 */
final readonly class ShopContext
{
    public function __construct(
        private Languages $languages,
        private HostValues $host,
        private ShopCurrency $currency,
    ) {
    }

    /**
     * @return array{store_name: string, store_description: string, language: string, locale: string, currency: string}
     */
    public function describe(string $locale): array
    {
        return [
            'store_name' => trim($this->host->siteName()),
            'store_description' => trim($this->host->siteDescription()),
            'language' => $this->languages->find($locale)->title ?? $locale,
            'locale' => $locale,
            'currency' => $this->currency->code(),
        ];
    }

    /**
     * The language an editor reads the back office in, which the site may not offer to its visitors, or write without
     * a country (`fr`): named after the language of the site it is the same as, by its code otherwise.
     *
     * @return array{language: string, locale: string}
     */
    public function editorLanguage(string $locale): array
    {
        $language = $this->languages->find($locale);

        foreach (null === $language ? $this->languages->active() : [] as $active) {
            if (self::languageCode($active->locale) === self::languageCode($locale)) {
                $language = $active;

                break;
            }
        }

        return ['language' => $language->title ?? $locale, 'locale' => $locale];
    }

    /**
     * The default language of the shop, the one of its back office: what a
     * label an editor reads in a form is written in.
     *
     * @return array{language: string, locale: string}
     */
    public function defaultLanguage(): array
    {
        $default = $this->languages->default();

        return ['language' => $default->title, 'locale' => $default->locale];
    }

    private static function languageCode(string $locale): string
    {
        return strtolower(preg_split('/[_-]/', $locale)[0] ?? $locale);
    }
}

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

namespace OpenStudio\CmsBundle\Symfony\Locale;

use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Symfony\Settings\SiteConfiguration;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The languages of the site, as the application configures them, the first
 * one being the default.
 *
 * The visitor reads the locale of the main request, as the router or a
 * listener of the application set it (`fr_FR`, or its code `fr`). The edited
 * language is asked by the `edit_locale` parameter of a screen and kept in the
 * session.
 */
final readonly class ConfiguredLanguages implements Languages
{
    public const string PARAMETER = 'edit_locale';

    public const string SESSION_KEY = 'openstudio_cms.edit_locale';

    public function __construct(
        private SiteConfiguration $configuration,
        private RequestStack $requestStack,
    ) {
    }

    public function active(): array
    {
        return array_values(array_filter(
            $this->configuration->languages(),
            static fn (Language $language): bool => $language->active,
        ));
    }

    public function default(): Language
    {
        return $this->configuration->languages()[0];
    }

    public function find(string $locale): ?Language
    {
        foreach ($this->configuration->languages() as $language) {
            if ($language->locale === $locale) {
                return $language;
            }
        }

        return null;
    }

    public function visitor(): Language
    {
        $request = $this->requestStack->getMainRequest();

        if (!$request instanceof Request) {
            return $this->default();
        }

        $locale = $request->getLocale();

        foreach ($this->active() as $language) {
            if ($language->locale === $locale || $language->code === $locale) {
                return $language;
            }
        }

        return $this->default();
    }

    public function edited(Request $request): Language
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        $requested = $this->offered($request->query->getString(self::PARAMETER));

        if ($requested instanceof Language) {
            $session?->set(self::SESSION_KEY, $requested->locale);

            return $requested;
        }

        $kept = $session?->get(self::SESSION_KEY);

        return (\is_string($kept) ? $this->offered($kept) : null) ?? $this->active()[0];
    }

    private function offered(string $locale): ?Language
    {
        $language = '' === $locale ? null : $this->find($locale);

        return true === $language?->active ? $language : null;
    }
}

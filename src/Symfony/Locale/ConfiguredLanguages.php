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

use OpenStudio\CmsBundle\Locale\EditedLocale;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Symfony\Settings\SiteConfiguration;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The languages of the site, as the application configures them, the first
 * one being the default.
 *
 * The visitor is read from the main request in this order: the locale of the
 * page found (`_cms_locale`), a locale the request was given (`_locale`, or a
 * locale other than its default one), the language whose domain is the host,
 * the default language. A locale is `fr_FR` or its code `fr`. The edited
 * language is asked by the `edit_locale` parameter of a screen and kept in the
 * session.
 */
final readonly class ConfiguredLanguages implements Languages
{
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

        $given = [$request->attributes->get('_cms_locale'), $request->attributes->get('_locale')];

        // A locale other than the default one of the request was given by somebody;
        // the default itself is what nobody set (a root, an unknown path).
        if ($request->getLocale() !== $request->getDefaultLocale()) {
            $given[] = $request->getLocale();
        }

        foreach ($given as $locale) {
            if (\is_string($locale) && null !== ($language = $this->activeLanguage($locale))) {
                return $language;
            }
        }

        $host = $request->getHost();

        foreach ($this->active() as $language) {
            if (null !== $language->domain && strtolower((string) parse_url($language->domain, \PHP_URL_HOST)) === strtolower($host)) {
                return $language;
            }
        }

        return $this->default();
    }

    /**
     * The root answers in the default language, and in the language whose domain is the host of the request: a
     * language that is neither has no root, its home page is served on its own address.
     */
    public function rootServes(string $locale): bool
    {
        if ($this->default()->locale === $locale) {
            return true;
        }

        $request = $this->requestStack->getMainRequest();
        $language = $this->find($locale);

        return $request instanceof Request
            && true === $language?->active
            && null !== $language->domain
            && strtolower((string) parse_url($language->domain, \PHP_URL_HOST)) === strtolower($request->getHost());
    }

    private function activeLanguage(string $locale): ?Language
    {
        foreach ($this->active() as $language) {
            if ($language->locale === $locale || $language->code === $locale) {
                return $language;
            }
        }

        return null;
    }

    public function edited(Request $request): Language
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        $requested = $this->offered($request->query->getString(EditedLocale::PARAMETER));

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

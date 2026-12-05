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

use OpenStudio\CmsBundle\Locale\EditedLocale;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use Symfony\Component\HttpFoundation\Request;

/**
 * The languages of a host held in memory, the first one being the default,
 * for the unit tests of the code that reads them.
 */
final class InMemoryLanguages implements Languages
{
    private const string SESSION_KEY = 'edit_locale';

    /**
     * @param list<Language> $languages
     * @param string|null    $visitor   the locale the visitor reads; null when outside a request
     * @param list<string>   $offRoot   the locales the root of the site does not answer in
     */
    public function __construct(
        private array $languages = [new Language('en_US', 'en', 'English')],
        public ?string $visitor = null,
        public array $offRoot = [],
    ) {
    }

    public function rootServes(string $locale): bool
    {
        return !\in_array($locale, $this->offRoot, true);
    }

    public function active(): array
    {
        return array_values(array_filter($this->languages, static fn (Language $language): bool => $language->active));
    }

    public function default(): Language
    {
        return $this->languages[0];
    }

    public function find(string $locale): ?Language
    {
        foreach ($this->languages as $language) {
            if ($language->locale === $locale) {
                return $language;
            }
        }

        return null;
    }

    public function visitor(): Language
    {
        return (null === $this->visitor ? null : $this->find($this->visitor)) ?? $this->default();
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
        $language = $this->find($locale);

        return true === $language?->active ? $language : null;
    }
}

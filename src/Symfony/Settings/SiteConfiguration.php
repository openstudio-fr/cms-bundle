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

namespace OpenStudio\CmsBundle\Symfony\Settings;

use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Settings\SenderRateLimit;

/**
 * What a Symfony application sets in its configuration rather than on a
 * screen: the values a Thelia shop keeps in its own configuration (name,
 * description, sender, address, rate limit of the forms, languages), and the
 * six settings of the product that no screen writes, with the defaults a
 * Thelia site reads when they were never saved.
 */
final readonly class SiteConfiguration
{
    public const string CACHE_TTL = 'cache_ttl';

    public const string HEADING_CHECK_MODE = 'heading_check_mode';

    public const string ACCESSIBILITY_CHECK_MODE = 'accessibility_check_mode';

    public const string FOOTER_MENU_HOOK = 'footer_menu_hook';

    public const string ITEM_CONTENT_HOOK = 'item_content_hook';

    public const string SITE_TYPOGRAPHY = 'site_typography';

    /**
     * @param int                                                                                                             $cacheTtl               seconds the menus and the sitemap are kept
     * @param string                                                                                                          $headingCheckMode       `block` keeps offline a page whose headings are broken; `warn` publishes it with a warning
     * @param string                                                                                                          $accessibilityCheckMode the same for an undescribed image or a link that says nothing
     * @param bool                                                                                                            $footerMenuHook         whether the footer menu is printed through the hook of the theme
     * @param bool                                                                                                            $itemContentHook        whether the content of a catalogue item is printed through the hook of the theme
     * @param string                                                                                                          $siteTypography         the typography of the site, in JSON; empty reads none
     * @param list<array{locale: string, code?: string, title?: string, domain?: string|null, active?: bool, visible?: bool}> $languages
     *                                                                                                                                                the languages of the site in the order it lists them, the first one being
     *                                                                                                                                                its default; the code defaults to the start of the locale, the title to
     *                                                                                                                                                the locale, a language to offered, shown and served on the address of the site
     */
    public function __construct(
        public string $siteName = '',
        public string $siteDescription = '',
        public string $senderAddress = '',
        public string $siteUrl = '',
        public bool $senderRateLimitActive = true,
        public int $senderAttempts = SenderRateLimit::DEFAULT_ATTEMPTS,
        public int $senderMinutes = SenderRateLimit::DEFAULT_MINUTES,
        public int $cacheTtl = 3600,
        public string $headingCheckMode = 'warn',
        public string $accessibilityCheckMode = 'warn',
        public bool $footerMenuHook = false,
        public bool $itemContentHook = true,
        public string $siteTypography = '',
        public array $languages = [['locale' => 'en_US', 'code' => 'en', 'title' => 'English']],
    ) {
        if ([] === $languages || false === ($languages[0]['active'] ?? true)) {
            throw new \InvalidArgumentException('The first language of the site is its default: it must be given, and offered.');
        }
    }

    /**
     * @return list<Language>
     */
    public function languages(): array
    {
        $languages = [];

        foreach ($this->languages as $language) {
            $languages[] = new Language(
                $language['locale'],
                $language['code'] ?? strtolower(substr($language['locale'], 0, 2)),
                $language['title'] ?? $language['locale'],
                $language['domain'] ?? null,
                $language['active'] ?? true,
                $language['visible'] ?? true,
            );
        }

        return $languages;
    }

    public function senderRateLimit(): SenderRateLimit
    {
        return new SenderRateLimit($this->senderRateLimitActive, $this->senderAttempts, $this->senderMinutes);
    }

    /**
     * The six settings, as the store of the product keeps them: strings.
     *
     * @return array<string, string>
     */
    public function settings(): array
    {
        return [
            self::CACHE_TTL => (string) $this->cacheTtl,
            self::HEADING_CHECK_MODE => $this->headingCheckMode,
            self::ACCESSIBILITY_CHECK_MODE => $this->accessibilityCheckMode,
            self::FOOTER_MENU_HOOK => $this->footerMenuHook ? '1' : '0',
            self::ITEM_CONTENT_HOOK => $this->itemContentHook ? '1' : '0',
            self::SITE_TYPOGRAPHY => $this->siteTypography,
        ];
    }
}

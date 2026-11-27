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

namespace OpenStudio\CmsBundle\Address;

use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Menu\SiteRoot;
use OpenStudio\CmsBundle\Settings\CmsSettings;

/**
 * The address a link of the site gives to a page: its absolute address, but
 * the root of its language for the home page, where the root answers in that
 * language (its own address answers 301 to it). What a menu, a sitemap, a
 * search result or a form links to; a crawler reports an address that
 * redirects instead of indexing it.
 *
 * A language the root does not serve and that has no domain of its own has its
 * home page on its own address: `homeIsOnRoot()` is the one place that says which.
 */
final readonly class PublicPageUrls
{
    public function __construct(
        private PageUrls $urls,
        private CmsSettings $settings,
        private Languages $languages,
    ) {
    }

    public function url(int $pageId, string $locale): ?string
    {
        return $this->urls([$pageId], $locale)[$pageId] ?? null;
    }

    /**
     * Whether the home page of the language is linked at the root: the root answers in the language
     * (`Languages::rootServes()`), or the language has a domain of its own.
     */
    public function homeIsOnRoot(string $locale): bool
    {
        return $this->languages->rootServes($locale) || null !== $this->languages->find($locale)?->domain;
    }

    /**
     * @param list<int> $pageIds
     *
     * @return array<int, string> by page id, the pages with no address left out
     */
    public function urls(array $pageIds, string $locale): array
    {
        $urls = $this->urls->urls($pageIds, $locale);
        $home = $this->settings->homePageId();

        if (null !== $home && isset($urls[$home]) && $this->homeIsOnRoot($locale)) {
            // The host stays the one of the language.
            $urls[$home] = SiteRoot::of($urls[$home]);
        }

        return $urls;
    }
}

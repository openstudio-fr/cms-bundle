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

namespace OpenStudio\CmsBundle\Page\Head;

use OpenStudio\CmsBundle\Address\PublicPageUrls;
use OpenStudio\CmsBundle\Address\SiteBase;
use OpenStudio\CmsBundle\Page\AdvertisedLanguages;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Settings\CmsSettings;

/**
 * The address of a page in a language, as a visitor or a crawler is sent to it: written once, for the
 * language switcher of a host and for the head of a page.
 *
 * A page not published in a language has no address there (serving another language's text under it is
 * worse than no alternate); the home page answers on the root of the site; any other page on its address,
 * under the base the visitor reaches the site on in that language.
 */
final readonly class PageAlternates
{
    public function __construct(
        private PublishedPageRepository $pages,
        private PublicPageUrls $urls,
        private CmsSettings $settings,
        private SiteBase $base,
        private AdvertisedLanguages $advertised,
    ) {
    }

    /**
     * @return string|null null when the page is not reachable in the language or has no address there
     */
    public function url(int $pageId, string $locale): ?string
    {
        if (!$this->pages->isReachable($pageId, $locale)) {
            return null;
        }

        if ($pageId === $this->settings->homePageId() && $this->urls->homeIsOnRoot($locale)) {
            return rtrim($this->base->of($locale), '/').'/';
        }

        // The home page of a language with no root is read on its own address: `url()` gives it.
        $address = $this->urls->url($pageId, $locale);

        if (null === $address || '' === $address) {
            return null;
        }

        $path = (string) parse_url($address, \PHP_URL_PATH);
        $query = (string) parse_url($address, \PHP_URL_QUERY);

        return $this->base->absolute('/'.ltrim($path, '/').('' === $query ? '' : '?'.$query), $locale);
    }

    /**
     * What a crawler is told: `url()` unless the page is noindex or not visible in the language (the one rule of AdvertisedLanguages).
     */
    public function advertisedUrl(int $pageId, string $locale): ?string
    {
        return $this->advertised->isAdvertised($pageId, $locale) ? $this->url($pageId, $locale) : null;
    }
}

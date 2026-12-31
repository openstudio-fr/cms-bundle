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
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\AdvertisedLanguages;
use OpenStudio\CmsBundle\Page\PublishedPage;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\HostValues;

/**
 * The head of a page, computed once: the title, the description, the robots, the canonical
 * address, the languages, what a share shows, the structured data and the trail. The rules
 * are written here and nowhere else; a host only hands the result on or prints it.
 */
final readonly class PageHeads
{
    public const string SHARE_TYPE = 'article';

    private const string SUMMARY_CARD = 'summary';

    private const string LARGE_IMAGE_CARD = 'summary_large_image';

    public function __construct(
        private HostValues $host,
        private CmsSettings $settings,
        private PublicPageUrls $urls,
        private PublishedPageRepository $publishedPages,
        private PageRows $pageRows,
        private AdvertisedLanguages $advertised,
        private Languages $languages,
        private PageAlternates $addresses,
        private SiteBase $base,
    ) {
    }

    /**
     * @param bool $standIn the page is shown on an address that does not exist (the 404 page): whatever it asks for, its canonical is its own address
     */
    public function of(PublishedPage $page, bool $standIn = false): PageHead
    {
        $locale = $page->locale;
        $texts = $this->pageRows->textsIn($page->id, $locale);
        $title = $this->firstNonEmpty($page->metaTitle, $page->title, $this->host->siteName());
        $description = $this->firstNonEmpty($page->metaDescription, $this->host->siteDescription());
        $alternates = $this->alternates($page);
        $image = $page->ogImage ?? $page->image;
        $canonical = $this->canonical($page, $standIn);

        return new PageHead(
            pageId: $page->id,
            locale: $locale,
            languageCode: $this->languages->find($locale)->code ?? strtolower(explode('_', $locale)[0]),
            title: $title,
            description: $description,
            metaRobots: $page->noindex || $page->nofollow
                ? ($page->noindex ? 'noindex' : 'index').', '.($page->nofollow ? 'nofollow' : 'follow')
                : null,
            robotsHeader: $page->noindex ? 'noindex'.($page->nofollow ? ', nofollow' : '') : null,
            canonical: $canonical['address'],
            canonicalIsDefault: $canonical['default'],
            alternates: $alternates,
            xDefault: $this->xDefault($alternates),
            shareTitle: $this->firstNonEmpty($page->ogTitle, $title),
            shareDescription: $this->firstNonEmpty($page->ogDescription, $description),
            shareImage: null === $image ? null : $this->base->absolute($image->url, $locale),
            shareType: self::SHARE_TYPE,
            twitterCard: self::SUMMARY_CARD === $page->twitterCard ? self::SUMMARY_CARD : self::LARGE_IMAGE_CARD,
            siteName: $this->host->siteName(),
            structuredData: [
                '@context' => 'https://schema.org/',
                '@type' => 'WebPage',
                'url' => $this->urls->url($page->id, $locale) ?? '',
                'name' => $texts->title,
                'description' => $texts->metaDescription,
            ],
            breadcrumb: $this->breadcrumb($page->id, $locale),
            standIn: $standIn,
        );
    }

    /**
     * A stand-in is the page served on an address that does not exist: it names its own address, before anything typed.
     * Else the address typed in the page when SEOne would take it, else the address of the page in its language
     * (`default`: nothing was asked for, a host may build its own).
     *
     * @return array{address: string, default: bool}
     */
    private function canonical(PublishedPage $page, bool $standIn): array
    {
        $own = $this->addresses->url($page->id, $page->locale);

        if ($standIn && null !== $own && '' !== $own) {
            return ['address' => $own, 'default' => false];
        }

        if (null !== $page->canonical && self::isAcceptedCanonical($page->canonical)) {
            return ['address' => $page->canonical, 'default' => false];
        }

        return ['address' => $own ?? '', 'default' => true];
    }

    /**
     * The rule of the canonical of SEOne (`SEOneUrlEvent::setUrl()`): a path, or a full address.
     */
    public static function isAcceptedCanonical(string $canonical): bool
    {
        return '' !== $canonical && ('/' === $canonical[0] || false !== filter_var($canonical, \FILTER_VALIDATE_URL));
    }

    /**
     * @return list<PageHeadAlternate>
     */
    private function alternates(PublishedPage $page): array
    {
        $addresses = [];

        foreach ($this->advertised->locales() as $locale) {
            $url = $this->addresses->advertisedUrl($page->id, $locale);

            if (null !== $url && '' !== $url) {
                $addresses[$locale] = $url;
            }
        }

        $alternates = [];

        foreach ($this->advertised->oneLanguagePerAddress($addresses) as $locale => $url) {
            $alternates[] = new PageHeadAlternate($locale, str_replace('_', '-', $locale), $url);
        }

        return $alternates;
    }

    /**
     * @param list<PageHeadAlternate> $alternates
     */
    private function xDefault(array $alternates): ?string
    {
        $default = $this->languages->default()->locale;

        foreach ($alternates as $alternate) {
            if ($alternate->locale === $default) {
                return $alternate->url;
            }
        }

        return null;
    }

    /**
     * Ancestors first, the page itself last. An ancestor a visitor cannot open is left out, and the home page: every trail
     * starts at the root of the site, so its own is empty. A cycle of parents stops at the first page seen twice.
     *
     * @return list<PageHeadCrumb>
     */
    private function breadcrumb(int $pageId, string $locale): array
    {
        $page = $this->pageRows->find($pageId);

        if (null === $page || $this->isHome($page)) {
            return [];
        }

        $trail = [$this->crumb($page, $locale)];
        $ancestor = $this->pageRows->find($page->parent);
        $climbed = [$page->id => true];

        while (null !== $ancestor && !isset($climbed[$ancestor->id])) {
            $climbed[$ancestor->id] = true;

            if (!$this->isHome($ancestor) && $this->publishedPages->isReachable($ancestor->id, $locale)) {
                array_unshift($trail, $this->crumb($ancestor, $locale));
            }

            $ancestor = $this->pageRows->find($ancestor->parent);
        }

        return $trail;
    }

    private function crumb(StoredPage $page, string $locale): PageHeadCrumb
    {
        return new PageHeadCrumb(
            // The home page answers on the root only: its own address is a 301 to it.
            $this->urls->url($page->id, $locale) ?? '',
            (string) $this->pageRows->textsIn($page->id, $locale)->title,
        );
    }

    private function isHome(StoredPage $page): bool
    {
        return $page->id === $this->settings->homePageId();
    }

    private function firstNonEmpty(?string ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            if (null !== $candidate && '' !== trim($candidate)) {
                return $candidate;
            }
        }

        return '';
    }
}

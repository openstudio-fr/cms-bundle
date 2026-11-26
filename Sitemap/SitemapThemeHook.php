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

namespace TheliaCMS\Sitemap;

use OpenStudio\CmsBundle\Address\PublicPageUrls;
use OpenStudio\CmsBundle\Page\AdvertisedLanguages;
use OpenStudio\CmsBundle\Page\ScheduledChanges;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Sitemap\SitemapCache;
use OpenStudio\CmsBundle\Sitemap\SitemapEntry;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\Hook\Theme\ThemeHookInterface;
use TheliaCMS\Http\CoreUrls;

/**
 * Adds the CMS pages to the sitemap of the theme.
 *
 * A theme opens its sitemap by calling `theme_hook('sitemap.urls')`, and any
 * module answers there. That is what a section registry would have been, minus
 * the registry: the theme decides where the entries go and the module decides
 * what they are.
 *
 * `lastmod` is the publication date, never the update date of the row. A row is
 * touched by things a reader never sees, and a sitemap that claims every page
 * changed last night is a sitemap a crawler learns to distrust.
 *
 * The answer is kept (`SitemapCache`), and a miss reads the pages once, with
 * their addresses, whatever their number.
 */
final readonly class SitemapThemeHook implements ThemeHookInterface
{
    private const int ADDRESSES_PER_QUERY = 500;

    public function __construct(
        private AdvertisedLanguages $advertised,
        private SitemapCache $cache,
        private RequestStack $requestStack,
        private ScheduledChanges $scheduledChanges,
        private PublicPageUrls $pageUrls,
        private PageRows $pages,
    ) {
    }

    public function supports(string $hookName): bool
    {
        return 'sitemap.urls' === $hookName;
    }

    public function render(string $hookName, array $parameters): string
    {
        $context = (string) ($parameters['context'] ?? '');

        // The theme splits its sitemap into contexts so a big catalogue can be
        // generated in pieces. Pages belong to the content one.
        if ('' !== $context && 'content' !== $context) {
            return '';
        }

        $requested = (string) ($parameters['lang'] ?? '');

        // A language is a code or a locale. Anything else matches no language, and
        // is refused before it can reach the key of the cache.
        if (1 !== preg_match('/^(?:[a-z]{2}(?:_[A-Z]{2})?)?$/', $requested)) {
            return '';
        }

        // Outside a request (the hook is also played from a command) Thelia has
        // no address to give, so there is no entry, and nothing worth keeping.
        if (null === CoreUrls::instance()) {
            return '';
        }

        $now = new \DateTimeImmutable();

        return $this->cache->get(
            $requested,
            $this->requestStack->getMainRequest()?->getHost() ?? 'cli',
            fn (): ?string => $this->xml($requested, $now),
            // Pages not online yet are not in the sitemap, so the date they
            // arrive is not read from it.
            fn (): ?\DateTimeImmutable => $this->scheduledChanges->nextAfter($now),
        );
    }

    /**
     * Null when the language asked for is none of the advertised ones.
     */
    private function xml(string $requested, \DateTimeImmutable $now): ?string
    {
        $locales = $this->locales($requested);

        if ([] === $locales) {
            return null;
        }

        $published = $this->publishedPages($now, $this->advertised->locales());
        $addresses = $this->addresses($published);

        $out = [];

        foreach ($published as $pageId => $publishedLocales) {
            $alternates = $this->alternates($addresses, $pageId, array_keys($publishedLocales));

            foreach ($locales as $locale) {
                if (!isset($publishedLocales[$locale], $alternates[$locale])) {
                    continue;
                }

                $out[] = SitemapEntry::toXml($alternates[$locale], $publishedLocales[$locale], $alternates);
            }
        }

        return implode("\n", $out);
    }

    /**
     * The page in every active language it is published in, itself included.
     *
     * @param array<string, array<int, string>> $addresses   by locale, then page id
     * @param list<string>                      $publishedIn
     *
     * @return array<string, string>
     */
    private function alternates(array $addresses, int $pageId, array $publishedIn): array
    {
        $alternates = [];

        foreach ($publishedIn as $locale) {
            $url = $addresses[$locale][$pageId] ?? null;

            if (null !== $url) {
                $alternates[$locale] = $url;
            }
        }

        return $alternates;
    }

    /**
     * Pages a visitor may reach, and when each language of them went live, in
     * one read and without reading any content.
     *
     * The same conditions as `PublishedPageRepository::isReachable()`: online,
     * in the language, with an HTML to serve. Which languages may be advertised,
     * entries and alternates alike, is the rule of `AdvertisedLanguages`: offered
     * and visible, which the locales given carry, and not marked noindex for the
     * page, which the storage leaves out. It also leaves out what no date brings
     * back; the window of publication is the rule of `StoredPage::liveAt()`, at
     * `$now`.
     *
     * @param list<string> $advertisedLocales
     *
     * @return array<int, array<string, \DateTimeImmutable>> page id, then locale
     */
    private function publishedPages(\DateTimeImmutable $now, array $advertisedLocales): array
    {
        $published = [];

        foreach ($this->pages->indexableLocales($advertisedLocales) as $row) {
            if ($row->isOnline($now)) {
                $published[$row->pageId][$row->locale] = $row->publishedAt;
            }
        }

        return $published;
    }

    /**
     * The addresses of every page, read in one statement per language and
     * batch: the home page on the root of the site.
     *
     * @param array<int, array<string, \DateTimeImmutable>> $published
     *
     * @return array<string, array<int, string>> by locale, then page id
     */
    private function addresses(array $published): array
    {
        $idsByLocale = [];

        foreach ($published as $pageId => $publishedLocales) {
            foreach (array_keys($publishedLocales) as $locale) {
                $idsByLocale[$locale][] = $pageId;
            }
        }

        $addresses = [];

        foreach ($idsByLocale as $locale => $ids) {
            $addresses[$locale] = [];

            foreach (array_chunk($ids, self::ADDRESSES_PER_QUERY) as $batch) {
                $addresses[$locale] += $this->pageUrls->urls($batch, (string) $locale);
            }
        }

        return $addresses;
    }

    /**
     * @return list<string>
     */
    private function locales(string $requested): array
    {
        $active = $this->advertised->locales();

        if ('' === $requested) {
            return $active;
        }

        // The theme passes either a locale or a two-letter code, depending on
        // how the sitemap was asked for.
        return array_values(array_filter(
            $active,
            static fn (string $locale): bool => $locale === $requested || str_starts_with($locale, $requested.'_'),
        ));
    }
}

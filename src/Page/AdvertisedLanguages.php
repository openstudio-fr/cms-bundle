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

namespace OpenStudio\CmsBundle\Page;

use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Storage\PageRows;

/**
 * Which languages of a page may be advertised to a crawler: the hreflang tags
 * and the sitemap, entries and alternates alike.
 *
 * One rule: a language that is not offered or not visible, and a language where
 * the page is noindex, are left out of both. The page itself is not touched: it
 * exists, and a visitor may go there, which is why the language switcher does
 * not ask.
 *
 * Whether the page is live and published in the language is another question
 * (`PublishedPageRepository::isReachable()` for a page asked about, the storage
 * of the sitemap for the whole site): this class only narrows what that lets
 * through.
 *
 * The sitemap reads every page at once and cannot ask page by page: it takes
 * `locales()`, and `PageRows::indexableLocales()` drops the noindex of each
 * page. `isAdvertised()` is the same rule for one page and one language.
 */
final readonly class AdvertisedLanguages
{
    public function __construct(
        private Languages $languages,
        private PageRows $pages,
    ) {
    }

    /**
     * The languages a crawler may be told of, in the order of the site.
     *
     * @return list<string> locales
     */
    public function locales(): array
    {
        $locales = [];

        foreach ($this->languages->active() as $language) {
            if ($language->visible) {
                $locales[] = $language->locale;
            }
        }

        return $locales;
    }

    public function isAdvertised(int $pageId, string $locale): bool
    {
        return \in_array($locale, $this->locales(), true) && 0 === $this->pages->textsIn($pageId, $locale)->noindex;
    }
}

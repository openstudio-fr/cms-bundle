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

/**
 * The absolute address a visitor reaches a page at, in a language: on the
 * domain of the language when it has one, else on the address of the site.
 * What a sitemap, a webhook, a canonical link or a mail gives to the outside.
 */
interface PageUrls
{
    /**
     * Null when the page has no address in this locale, or when the host
     * cannot say on which address the site is served: no host is made up.
     */
    public function url(int $pageId, string $locale): ?string;

    /**
     * The same for many pages of one locale, read at once: the pages with no
     * address are left out.
     *
     * @param list<int> $pageIds
     *
     * @return array<int, string> by page id
     */
    public function urls(array $pageIds, string $locale): array;

    /**
     * The path the site serves the page at in a language, for a link of the screens (the preview of a page): never
     * the address of a language's domain, never null. A page with no address in the language gets what the host
     * answers to it instead: Thelia, the address its URL service falls back on; Symfony, the empty string, no route
     * answering a page that has no address.
     */
    public function path(int $pageId, string $locale): string;
}

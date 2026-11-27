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

namespace OpenStudio\CmsBundle\Symfony\Address;

use OpenStudio\CmsBundle\Address\PageAddressResolver;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Vitrine\ReservedPaths;
use OpenStudio\CmsBundle\Vitrine\RewrittenAddressReachability;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads a path as the site does, before any route of the application: the trailing slash of a page address, the
 * root, a page address, a former one. The one resolution, called by `PageAddressListener` for the path of the
 * request and by the read API for the path it was asked about.
 *
 * Null when no page answers: the router goes on (the listener), or the address is not found (the API).
 */
final readonly class AddressResolution
{
    private PageAddressResolver $resolver;

    public function __construct(
        DbalPageAddresses $addresses,
        private RewrittenAddressReachability $reachability,
        private CmsSettings $settings,
        private PublishedPageRepository $pages,
        private Languages $languages,
    ) {
        // The table alone: a path no page answers on goes to the router, which matches the routes once.
        $this->resolver = new PageAddressResolver($addresses->rowsOnly());
    }

    /**
     * @param string $path  the path asked, leading slash and percent encoding included
     * @param string $query the query string of the asked address, kept by the redirect of a trailing slash
     */
    public function resolve(Request $request, string $path, string $query = ''): ?AddressAnswer
    {
        $base = $request->getSchemeAndHttpHost().$request->getBaseUrl();

        if ($this->isTrailingSlashOfAPage($request, $path)) {
            return AddressAnswer::redirect($base.rtrim($path, '/').('' === $query ? '' : '?'.$query));
        }

        if ('/' === $path) {
            return $this->home();
        }

        $resolved = $this->resolver->resolve($path);

        if (null === $resolved) {
            return null;
        }

        if (null !== $resolved->redirectTo) {
            $target = implode('/', array_map(rawurlencode(...), explode('/', $resolved->redirectTo)));

            return AddressAnswer::redirect($base.'/'.$target, $resolved->pageId, $resolved->locale);
        }

        return AddressAnswer::page($resolved->pageId, $resolved->locale);
    }

    /**
     * An address that differs from a page address (or a former one) only by trailing slashes, asked by a
     * safe method: the same rule as on Thelia, which cuts them all in one hop.
     */
    private function isTrailingSlashOfAPage(Request $request, string $path): bool
    {
        if (!$request->isMethodSafe() || '/' === $path || !str_ends_with($path, '/')) {
            return false;
        }

        // The table holds that address as received: it is the site saying that form is its own.
        if ($this->reachability->isKnown($path)) {
            return false;
        }

        $cut = rtrim($path, '/');

        return '' !== $cut && !ReservedPaths::isReserved($cut) && $this->reachability->answers($cut);
    }

    private function home(): ?AddressAnswer
    {
        $homeId = $this->settings->homePageId();

        if (null === $homeId) {
            return null;
        }

        $locale = $this->languages->visitor()->locale;

        return $this->pages->isReachable($homeId, $locale) ? AddressAnswer::home($homeId, $locale) : null;
    }
}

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
use OpenStudio\CmsBundle\Settings\HostValues;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The address a visitor reaches the site on, in a language: what turns a path
 * (the address of an image, of a page) into one a third party can fetch.
 *
 * The domain of the language when it is active and has one (a host serves one
 * per language), else the address of the site the host is told, else the scheme,
 * host and base path (the sub-folder the site is served under) of the request
 * being served, else nothing.
 */
final readonly class SiteBase
{
    public function __construct(
        private HostValues $host,
        private Languages $languages,
        private RequestStack $requestStack,
    ) {
    }

    /**
     * The base in `$locale`, as the host gives it (a trailing slash may be there), '' when nothing tells it.
     */
    public function of(string $locale): string
    {
        // A language has a domain of its own only while the host serves one per language.
        $language = $this->languages->find($locale);

        if (true === $language?->active && null !== $language->domain) {
            return $language->domain;
        }

        $configured = $this->host->siteUrl();

        if ('' !== $configured) {
            return $configured;
        }

        $request = $this->requestStack->getMainRequest();

        // A site served under a sub-folder of its host (`/sub`) is reached there, not at the root of the host.
        return null === $request ? '' : $request->getSchemeAndHttpHost().$request->getBasePath();
    }

    /**
     * An address a third party can fetch: a full address stays as it is, a path goes under the base; with no base, the path as it is.
     */
    public function absolute(string $address, string $locale): string
    {
        if (1 === preg_match('#^([a-z][a-z0-9+.-]*:)?//#i', $address)) {
            return $address;
        }

        $base = $this->of($locale);

        return '' === $base ? $address : rtrim($base, '/').'/'.ltrim($address, '/');
    }
}

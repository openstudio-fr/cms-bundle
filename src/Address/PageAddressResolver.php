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
 * Reads an incoming path as a page of the site: what a host router asks
 * before any route of its own.
 */
final readonly class PageAddressResolver
{
    public function __construct(
        private PageAddresses $addresses,
    ) {
    }

    /**
     * The page this path leads to, or null when no page answers on it.
     *
     * The path is the one of the request, leading slash and percent encoding
     * included; it is decoded once and matched byte for byte, trailing slash
     * included: `/contact/` is not `/contact`, whose redirection is a matter
     * of the site, not of its addresses.
     */
    public function resolve(string $path): ?ResolvedAddress
    {
        $address = rawurldecode(ltrim($path, '/'));

        if ('' === $address || \strlen($address) > PageAddresses::MAX_BYTES) {
            return null;
        }

        $holder = $this->addresses->holder($address);

        if (Holding::Page === $holder->holding && null !== $holder->pageId && null !== $holder->locale) {
            return new ResolvedAddress($holder->pageId, $holder->locale);
        }

        if (Holding::Former !== $holder->holding || null === $holder->pageId || null === $holder->locale) {
            return null;
        }

        $current = $this->addresses->current($holder->pageId, $holder->locale);

        if (null === $current || $current === $address) {
            return null;
        }

        return new ResolvedAddress($holder->pageId, $holder->locale, $current);
    }
}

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

use OpenStudio\CmsBundle\Page\RemovedAddresses;

/**
 * Where the pages of the site answer: one address per page and language, each
 * one unique on the site, and the former addresses of a page answering 301 to
 * its current one.
 *
 * An address is a path as the site stores it: no leading slash, lowercase
 * (accents, dots and `.html` kept as given), at most MAX_BYTES bytes, and
 * compared byte for byte: a host never folds case nor rewrites an address
 * it is given, so that the address a page answers on is the one the core
 * wrote, and the one it announces.
 * The rules that build an address, refuse a reserved first segment and keep it
 * unique are the core's (`CmsUrlService`, `PageSlugSource`): a host only
 * stores what it is given, and says who holds a path.
 */
interface PageAddresses
{
    /** The longest address a host stores, in bytes. */
    public const int MAX_BYTES = 255;

    /**
     * Points the page at this address in this locale. The address it had
     * there answers 301 to the new one, and so do the addresses that already
     * answered 301 to the old one. A former address of any object, or the
     * obsolete address of an object gone, is taken over; writing the current
     * address again changes nothing.
     *
     * Runs in the transaction of the caller.
     *
     * @throws AddressTakenException     when another object, or this page in another locale, answers on it
     * @throws \InvalidArgumentException when the address is empty, starts with a slash, holds a capital letter or is longer than MAX_BYTES
     */
    public function write(int $pageId, string $locale, string $address): void;

    /** The address the page answers on in this locale, or null when it has none. */
    public function current(int $pageId, string $locale): ?string;

    /**
     * The current addresses of these pages in one locale, read at once: the
     * pages with none are left out.
     *
     * @param list<int> $pageIds
     *
     * @return array<int, string> by page id
     */
    public function currentOf(array $pageIds, string $locale): array;

    /**
     * The locales the page has a current address in.
     *
     * @return list<string>
     */
    public function locales(int $pageId): array;

    /** Who answers on this address, read byte for byte. */
    public function holder(string $address): AddressHolder;

    /**
     * Removes every address of these pages, former ones included, and every
     * address of any object that answered 301 to one of them: a redirection
     * to an address gone leads nowhere. Runs in the transaction of the caller.
     *
     * @param list<int> $pageIds
     */
    public function removeOfPages(array $pageIds): RemovedAddresses;

    /** The same for every page of the site: what turning the product off asks. */
    public function removeOfAllPages(): RemovedAddresses;
}

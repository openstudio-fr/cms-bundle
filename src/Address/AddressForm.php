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
 * The form every address of a page has, whatever the host: what
 * PageAddresses::write() refuses before anything is stored.
 */
final class AddressForm
{
    /**
     * @throws \InvalidArgumentException when the address is empty, starts with a slash, holds a capital letter or is longer than PageAddresses::MAX_BYTES
     */
    public static function check(string $address): void
    {
        if ('' === $address || str_starts_with($address, '/')) {
            throw new \InvalidArgumentException(\sprintf('"%s" cannot be the address of a page: it is a path, not empty, with no leading slash.', $address));
        }

        if (\strlen($address) > PageAddresses::MAX_BYTES) {
            throw new \InvalidArgumentException(\sprintf('"%s" is longer than %d bytes.', $address, PageAddresses::MAX_BYTES));
        }

        if (mb_strtolower($address, 'UTF-8') !== $address) {
            throw new \InvalidArgumentException(\sprintf('"%s" holds a capital letter: the address of a page is lowercase.', $address));
        }
    }
}

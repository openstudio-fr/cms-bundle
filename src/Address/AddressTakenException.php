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
 * The address written for a page is already the address of another object,
 * or of the same page in another language.
 */
final class AddressTakenException extends \InvalidArgumentException
{
    public function __construct(
        public readonly string $address,
        public readonly AddressHolder $holder,
    ) {
        parent::__construct(\sprintf('"%s" is already the address of %s.', $address, $holder->describe()));
    }
}

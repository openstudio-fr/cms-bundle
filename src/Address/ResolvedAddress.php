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
 * The page an incoming address leads to: served there, or sent with a 301 to
 * the address it answers on now.
 */
final readonly class ResolvedAddress
{
    /**
     * @param string|null $redirectTo the current address of the page, when the one asked is a former one
     */
    public function __construct(
        public int $pageId,
        public string $locale,
        public ?string $redirectTo = null,
    ) {
    }
}

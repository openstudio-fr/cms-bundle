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
 * What answers on an address of the site.
 */
enum Holding: string
{
    /** Nothing: the address is free. */
    case Nobody = 'nobody';

    /** A page, in one locale: its current address. */
    case Page = 'page';

    /**
     * A former address that answers 301 to a current one, or the obsolete
     * address of an object gone: it belongs to nobody any more, and a page may
     * take it.
     */
    case Former = 'former';

    /** Another object of the host: a product, a category, a route it keeps. */
    case OtherObject = 'other';
}

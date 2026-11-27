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

/**
 * What an address leads to: a page on its own address, the home page on the root, or a redirect.
 */
enum AddressAnswerKind
{
    case Page;
    case Home;
    case Redirect;
}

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

namespace OpenStudio\CmsBundle\Symfony\Generation;

use OpenStudio\CmsBundle\Generation\ShopCurrency;

/**
 * A Symfony host sells nothing through the bundle: the model is told of no currency.
 */
final readonly class NoShopCurrency implements ShopCurrency
{
    public function code(): string
    {
        return '';
    }
}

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

namespace OpenStudio\CmsBundle\Generation;

/**
 * The currency the site sells in, as the model is told about the site it writes for (ShopContext). Read at every
 * call: a setting, not a constant. The Thelia adapter gives the default currency of the shop; a host that sells
 * nothing gives none.
 */
interface ShopCurrency
{
    /**
     * The code of the currency (`EUR`), an empty string when the host has none.
     */
    public function code(): string;
}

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

namespace OpenStudio\CmsBundle\Symfony\Catalogue;

use OpenStudio\CmsBundle\Catalogue\OfferedItemTypes;

/**
 * A Symfony application has no catalogue items: its page templates apply to pages, and no screen asks.
 */
final readonly class NoItemTypes implements OfferedItemTypes
{
    public function all(): array
    {
        return [];
    }
}

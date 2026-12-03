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

namespace App\Tests\Support;

use OpenStudio\CmsBundle\Generation\GeneratorAvailability;

/**
 * A generator available for every usage, on a host that serves none of its routes: the state a host is in between the
 * availability port and the routes of the generator.
 */
final readonly class GeneratorAvailableEverywhere implements GeneratorAvailability
{
    public function isAvailable(string $usage): bool
    {
        return true;
    }
}

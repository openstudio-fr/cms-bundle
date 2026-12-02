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

use OpenStudio\CmsBundle\Generation\GeneratorAvailability;

/**
 * No generator on a Symfony host yet (step 7 replaces it): every usage is unavailable, so the screens offer no button
 * that calls one.
 */
final readonly class NoGeneratorAvailability implements GeneratorAvailability
{
    public function isAvailable(string $usage): bool
    {
        return false;
    }
}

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

use OpenStudio\CmsBundle\Generation\Ai\Gateway\CallCosts;

/**
 * What a call to the model cost, on a Symfony host: unknown. The usage log keeps tokens and no price, so no line has a
 * cost, whatever its id.
 */
final readonly class NullCallCosts implements CallCosts
{
    public function of(int $logId): ?string
    {
        return null;
    }

    public function known(): bool
    {
        return false;
    }
}

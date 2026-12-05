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

namespace OpenStudio\CmsBundle\Tests\Unit\Settings;

use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Settings\SenderRateLimit;
use OpenStudio\CmsBundle\Tests\Contract\Settings\HostValuesContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryHostValues;
use PHPUnit\Framework\TestCase;

/**
 * The double the unit tests of the core read the values of a host from holds
 * to the contract, as the adapters do.
 */
final class InMemoryHostValuesTest extends TestCase
{
    use HostValuesContract;

    protected function hostWith(array $values): HostValues
    {
        return new InMemoryHostValues(
            $values['siteName'] ?? '',
            $values['siteDescription'] ?? '',
            $values['senderAddress'] ?? '',
            $values['siteUrl'] ?? '',
            new SenderRateLimit(
                $values['senderRateLimitActive'] ?? true,
                $values['senderAttempts'] ?? SenderRateLimit::DEFAULT_ATTEMPTS,
                $values['senderMinutes'] ?? SenderRateLimit::DEFAULT_MINUTES,
            ),
        );
    }
}

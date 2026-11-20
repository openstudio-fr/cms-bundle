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

namespace OpenStudio\CmsBundle\Settings;

/**
 * How many messages one sender may post to one form before waiting, and how
 * long. A count below one reads one: a limit of zero would refuse every
 * message, which no site asks for.
 */
final readonly class SenderRateLimit
{
    public const int DEFAULT_ATTEMPTS = 6;

    public const int DEFAULT_MINUTES = 60;

    public int $attempts;

    public int $minutes;

    public function __construct(
        public bool $active = true,
        int $attempts = self::DEFAULT_ATTEMPTS,
        int $minutes = self::DEFAULT_MINUTES,
    ) {
        $this->attempts = max(1, $attempts);
        $this->minutes = max(1, $minutes);
    }
}

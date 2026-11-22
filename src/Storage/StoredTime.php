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

namespace OpenStudio\CmsBundle\Storage;

use Symfony\Component\Clock\Clock;

/**
 * A date as the tables keep it: a string to the second, in the time zone of
 * PHP in the host (decided on 2026-11-22). Every adapter writes and compares
 * dates in this form, read from the clock of the core, never from the clock
 * of the database (`NOW()`): a test that fixes the clock fixes what is
 * stored.
 *
 * The time zone of the database session is left to the host. The columns are
 * TIMESTAMP: a string goes in and comes back as it was as long as that zone
 * does not change. An hour repeated at the autumn change of a local zone
 * reads as one.
 */
final class StoredTime
{
    public const string FORMAT = 'Y-m-d H:i:s';

    public static function now(): string
    {
        return self::of(Clock::get()->now());
    }

    public static function of(\DateTimeInterface $time): string
    {
        return \DateTimeImmutable::createFromInterface($time)
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
            ->format(self::FORMAT);
    }

    /** A date as a table holds it, read in the time zone of PHP. */
    public static function read(string $stored): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat('!'.self::FORMAT, $stored, new \DateTimeZone(date_default_timezone_get()))
            ?: throw new \InvalidArgumentException(\sprintf('Not a stored date: "%s".', $stored));
    }
}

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

namespace OpenStudio\CmsBundle\Form\Storage;

use OpenStudio\CmsBundle\Form\ThrottleScope;

/**
 * The counters of the rate limit of the public forms: one row per scope and subject, a fixed window
 * that opens with the first hit and closes `seconds` later.
 *
 * A hit is ONE statement on each adapter, serialised by the primary key: reading the counter and then
 * writing it lets every request that read the same value through. The count comes back on the connection
 * that ran the statement, so two concurrent hits never read the same count. The subject is stored as
 * given (the service hashes it); the dates come from the date given, compared as strings in the time zone
 * of PHP, never from the clock of the database.
 */
interface ThrottleCounter
{
    /**
     * Counts one more hit and gives the count of the window it falls in. A hit at or after the closing
     * of the window opens a new one: the count is 1 and the window closes `$windowSeconds` after `$now`.
     * A hit inside the window keeps its closing.
     */
    public function hit(ThrottleScope $scope, string $subject, \DateTimeImmutable $now, int $windowSeconds): int;

    /** How many counters have closed their window at the date or before. */
    public function countClosed(\DateTimeImmutable $now): int;

    /**
     * Deletes the counters whose window has closed at the date or before.
     *
     * @return int how many were deleted
     */
    public function removeClosed(\DateTimeImmutable $now): int;
}

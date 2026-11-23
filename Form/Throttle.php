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

namespace TheliaCMS\Form;

use OpenStudio\CmsBundle\Form\Storage\ThrottleCounter;
use OpenStudio\CmsBundle\Form\ThrottleScope;
use OpenStudio\CmsBundle\Maintenance\MaintenancePurge;
use OpenStudio\CmsBundle\Maintenance\PurgeReport;
use Symfony\Component\Clock\Clock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Counts, in the database, how often something happened within a window, and
 * says whether this time is still within the limit.
 *
 * One statement per count, in the storage port (`ThrottleCounter`). Reading
 * the counter and then writing it lets every request that read the same value
 * through, and a script posting in parallel is precisely that: twenty posts on
 * a fresh counter all read zero. The upsert of the port is serialised by the
 * primary key and hands back the count it wrote on its own connection.
 *
 * The window is fixed: it opens with the first hit and closes `seconds` later,
 * whatever happens in between, and the next hit after that counts from one.
 *
 * What is counted is stored as a keyed hash: an address in clear in a table of
 * counters is a list of who wrote to the site.
 */
final readonly class Throttle implements MaintenancePurge
{
    public function __construct(
        private ThrottleCounter $counters,
        #[Autowire('%kernel.secret%')]
        private string $applicationSecret,
    ) {
    }

    /**
     * Counts one more hit and says whether it is within the limit.
     *
     * @param string $subject what is counted, in clear: hashed here
     */
    public function hit(ThrottleScope $scope, string $subject, int $limit, int $seconds, ?\DateTimeImmutable $now = null): bool
    {
        return $this->counters->hit($scope, $this->hash($scope, $subject), $now ?? Clock::get()->now(), max(1, $seconds)) <= $limit;
    }

    /**
     * Drops the counters whose window has closed.
     *
     * @return int how many were dropped, or would be on a dry run
     */
    public function purge(?\DateTimeImmutable $now = null, bool $dryRun = false): int
    {
        $now ??= Clock::get()->now();

        return $dryRun ? $this->counters->countClosed($now) : $this->counters->removeClosed($now);
    }

    private function hash(ThrottleScope $scope, string $subject): string
    {
        return hash_hmac(
            'sha256',
            $scope->value.'|'.$subject,
            hash_hmac('sha256', 'thelia-cms.form-throttle', $this->applicationSecret),
        );
    }

    public function purgeDue(bool $dryRun): PurgeReport
    {
        return new PurgeReport('CMS form counters past their window', $this->purge(dryRun: $dryRun), $dryRun);
    }
}

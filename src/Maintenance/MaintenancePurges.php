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

namespace OpenStudio\CmsBundle\Maintenance;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Every purge of the product, run one after the other.
 */
final readonly class MaintenancePurges
{
    /** @var list<MaintenancePurge> */
    private array $purges;

    /**
     * @param iterable<MaintenancePurge> $purges
     */
    public function __construct(#[AutowireIterator(MaintenancePurge::TAG)] iterable $purges)
    {
        $this->purges = array_values([...$purges]);
    }

    /**
     * @return list<PurgeReport> one per purge, in the order they ran
     */
    public function run(bool $dryRun): array
    {
        return array_map(static fn (MaintenancePurge $purge): PurgeReport => $purge->purgeDue($dryRun), $this->purges);
    }
}

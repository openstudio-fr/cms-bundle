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

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Data the product keeps for a while, then lets go: answers of a form past
 * their retention, counters past their window, prompts the AI log no longer
 * keeps, pages past their time in the bin. The host runs every purge on its
 * own schedule: on Thelia the maintenance of the shop (`MAINTENANCE_PURGE`),
 * on Symfony the command `openstudio_cms:maintenance:purge`.
 */
#[AutoconfigureTag(MaintenancePurge::TAG)]
interface MaintenancePurge
{
    public const string TAG = 'openstudio_cms.maintenance_purge';

    /**
     * Lets go of what is due; in a dry run, counts it and changes nothing:
     * personal data is no place to find out an option was not honoured.
     */
    public function purgeDue(bool $dryRun): PurgeReport;
}

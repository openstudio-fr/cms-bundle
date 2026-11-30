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

namespace OpenStudio\CmsBundle\Http\Admin;

use OpenStudio\CmsBundle\Security\CmsResources;

/**
 * Where a change made on a screen is written down, so that somebody can answer "who unpublished that page?".
 *
 * An entry carries what was done (`CREATE`, `UPDATE`, `DELETE`, `PUBLISH`…), the resource it is filed under, the id of
 * the object, a message for a person and the administrator who did it. Nothing is written outside a request: the same
 * writers run from commands and from the installer, where there is nobody to blame.
 */
interface ActivityLog
{
    public function record(string $action, int $objectId, string $message, string $resource = CmsResources::PAGE): void;
}

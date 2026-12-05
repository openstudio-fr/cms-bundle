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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Security\CmsResources;

/**
 * An activity log held in a list. Like the real ones, it writes nothing while no request is served.
 */
final class InMemoryActivityLog implements ActivityLog
{
    public const string ADMINISTRATOR = '42';

    public bool $inRequest = true;

    /** @var list<array{action: string, resource: string, objectId: int, message: string, administrator: string}> */
    public array $entries = [];

    public function record(string $action, int $objectId, string $message, string $resource = CmsResources::PAGE): void
    {
        if (!$this->inRequest) {
            return;
        }

        $this->entries[] = ['action' => $action, 'resource' => $resource, 'objectId' => $objectId, 'message' => $message, 'administrator' => self::ADMINISTRATOR];
    }
}

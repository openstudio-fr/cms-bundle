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

namespace OpenStudio\CmsBundle\Symfony\Http;

use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The activity log of a Symfony host: one entry of the PSR-3 logger of the application at the `info` level, the
 * context holding the action, the resource, the id of the object, the administrator and the path. No table of the
 * bundle: the host sends its channel where it wants (file, Monolog handler, a service that reads it). Nothing is
 * written outside a request, as on Thelia.
 */
final readonly class PsrActivityLog implements ActivityLog
{
    public function __construct(
        private LoggerInterface $logger,
        private RequestStack $requestStack,
        private AdministratorAccess $access,
    ) {
    }

    public function record(string $action, int $objectId, string $message, string $resource = CmsResources::PAGE): void
    {
        $request = $this->requestStack->getCurrentRequest();

        if (null === $request) {
            return;
        }

        $this->logger->info($message, [
            'action' => $action,
            'resource' => $resource,
            'object_id' => $objectId,
            'administrator_id' => $this->access->administratorId(),
            'path' => $request->getPathInfo(),
        ]);
    }
}

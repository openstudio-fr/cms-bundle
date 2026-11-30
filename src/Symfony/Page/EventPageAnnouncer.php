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

namespace OpenStudio\CmsBundle\Symfony\Page;

use OpenStudio\CmsBundle\Page\PageAnnouncer;
use OpenStudio\CmsBundle\Page\PagePublished;
use OpenStudio\CmsBundle\Page\PageTakenOffline;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * A page that went online or offline is told to the application as an event, `PagePublished` or `PageTakenOffline`:
 * what it does with it (a webhook of its own, a cache purge, a message) is its business.
 */
final readonly class EventPageAnnouncer implements PageAnnouncer
{
    public function __construct(
        private EventDispatcherInterface $events,
        private LoggerInterface $logger,
    ) {
    }

    public function published(int $pageId, string $locale): void
    {
        $this->announce(new PagePublished($pageId, $locale));
    }

    public function takenOffline(int $pageId, string $locale): void
    {
        $this->announce(new PageTakenOffline($pageId, $locale));
    }

    private function announce(PagePublished|PageTakenOffline $event): void
    {
        // A listener that fails never undoes the change: it is committed already, as the publisher of the webhooks never throws on Thelia.
        try {
            $this->events->dispatch($event);
        } catch (\Throwable $throwable) {
            $this->logger->error('Thelia CMS: a listener of a page change failed: {reason}', ['reason' => $throwable->getMessage()]);
        }
    }
}

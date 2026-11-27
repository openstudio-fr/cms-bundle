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

namespace OpenStudio\CmsBundle\Symfony\Form;

use OpenStudio\CmsBundle\Form\FormSubmitted;
use OpenStudio\CmsBundle\Form\Mail\SubmissionAnnouncer;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * A kept submission is told to the application as an event, `FormSubmitted`: what it does with it (a webhook of its own,
 * a message, a CRM) is its business.
 */
final readonly class EventSubmissionAnnouncer implements SubmissionAnnouncer
{
    public function __construct(
        private EventDispatcherInterface $events,
        private LoggerInterface $logger,
    ) {
    }

    public function announce(FormSubmitted $submitted): void
    {
        // A listener that fails loses no message: it is kept already, as the publisher of the webhooks never throws on Thelia.
        try {
            $this->events->dispatch($submitted);
        } catch (\Throwable $throwable) {
            $this->logger->error('Thelia CMS: a listener of a kept form submission failed: {reason}', ['reason' => $throwable->getMessage()]);
        }
    }
}

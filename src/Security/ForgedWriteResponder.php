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

namespace OpenStudio\CmsBundle\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Answers a forged write the way the scripts of the screens read a refusal:
 * JSON with an `error` they show, plain text for a form the browser posted.
 * Before the error pages of the host, which would answer a script with HTML
 * (on Thelia, the listener of HTTP exceptions runs at 128).
 */
final readonly class ForgedWriteResponder
{
    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: 130)]
    public function onKernelException(ExceptionEvent $event): void
    {
        if (!$event->getThrowable() instanceof ForgedWriteException) {
            return;
        }

        $event->setResponse($event->getRequest()->isXmlHttpRequest()
            ? new JsonResponse(['error' => ForgedWriteException::MESSAGE], Response::HTTP_FORBIDDEN)
            : new Response(ForgedWriteException::MESSAGE, Response::HTTP_FORBIDDEN));
    }
}

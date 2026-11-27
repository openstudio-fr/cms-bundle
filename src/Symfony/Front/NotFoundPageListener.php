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

namespace OpenStudio\CmsBundle\Symfony\Front;

use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\StandInPage;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Serves the page configured for a missing address, in the language of the visitor.
 *
 * Priority -64: above the error listener of Symfony (-128), which would answer with its own page, and
 * below the listeners of the application at their default priority, which may answer first.
 */
final readonly class NotFoundPageListener
{
    public function __construct(
        private StandInPage $standIn,
        private Languages $languages,
    ) {
    }

    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: -64)]
    public function __invoke(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest() || !$event->getThrowable() instanceof NotFoundHttpException) {
            return;
        }

        $request = $event->getRequest();
        $page = $this->standIn->find($request, $this->languages->visitor()->locale);

        if (null === $page) {
            return;
        }

        $response = $this->standIn->respond($request, $page);

        if (null !== $response) {
            $event->setResponse($response);
        }
    }
}

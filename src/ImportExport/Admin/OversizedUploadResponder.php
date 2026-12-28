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

namespace OpenStudio\CmsBundle\ImportExport\Admin;

use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Security\ForgedWriteException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Says that a file is too large when PHP dropped it.
 *
 * PHP empties a request heavier than `post_max_size`, token included: the guard then takes it for a forged one. Nothing
 * was written, and the administrator had the right to be there: the guard checks it before the token.
 */
final readonly class OversizedUploadResponder
{
    public function __construct(
        private AdminControllerSupport $support,
        private TransferLimits $limits,
    ) {
    }

    // Before ForgedWriteResponder.
    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: 131)]
    public function onKernelException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->getThrowable() instanceof ForgedWriteException || SiteTransferController::CHECK_ROUTE !== $request->attributes->get('_route') || !self::wasEmptied($request)) {
            return;
        }

        $this->support->flash($request, 'danger', $this->limits->tooLargeMessage());
        $event->setResponse($this->support->redirect(SiteTransferController::SCREEN_ROUTE));
    }

    private static function wasEmptied(Request $request): bool
    {
        $ceiling = ini_parse_quantity((string) \ini_get('post_max_size'));

        return $ceiling > 0
            && 0 === $request->request->count()
            && 0 === $request->files->count()
            && (int) $request->server->get('CONTENT_LENGTH') > $ceiling;
    }
}

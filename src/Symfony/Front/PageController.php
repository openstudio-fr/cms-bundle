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

use OpenStudio\CmsBundle\Page\PageResponder;
use OpenStudio\CmsBundle\Symfony\Address\PageAddressListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * Serves the page that `PageAddressListener` found for the request. No route attribute: Thelia reads
 * every attribute of the module folder, and this class is not its to serve.
 */
#[AsController]
final readonly class PageController
{
    public function __construct(
        private PageResponder $responder,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        return $this->responder->respond(
            $request,
            $request->attributes->getInt(PageAddressListener::PAGE),
            $request->attributes->getString(PageAddressListener::LOCALE),
        );
    }
}

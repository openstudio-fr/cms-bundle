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

namespace OpenStudio\CmsBundle\Symfony\Address;

use OpenStudio\CmsBundle\Address\PageAddressResolver;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Serves the addresses of the pages before the routes of the application, as
 * the rewriting router does on Thelia: a path a page answers on gets the page
 * and its locale on the request; a former address answers 301 to the current
 * one; any other path goes on to the router.
 *
 * Runs just above the RouterListener of Symfony (32), on the main request only.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 33)]
final readonly class PageAddressListener
{
    /** The request attribute that carries the id of the page. */
    public const string PAGE = '_cms_page_id';

    /** The request attribute that carries the locale the page is read in. */
    public const string LOCALE = '_cms_locale';

    /** The name of the route a page is served under. */
    public const string ROUTE = 'openstudio_cms_page';

    private PageAddressResolver $resolver;

    /**
     * @param string|null $pageController the controller that renders a page, given to SymfonyServices::configure(); null leaves it to the application
     */
    public function __construct(
        DbalPageAddresses $addresses,
        private ?string $pageController = null,
    ) {
        // The table alone: a path no page answers on goes to the router, which matches the routes once.
        $this->resolver = new PageAddressResolver($addresses->rowsOnly());
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || $request->attributes->has('_controller')) {
            return;
        }

        $resolved = $this->resolver->resolve($request->getPathInfo());

        if (null === $resolved) {
            return;
        }

        if (null !== $resolved->redirectTo) {
            $path = implode('/', array_map(rawurlencode(...), explode('/', $resolved->redirectTo)));
            $event->setResponse(new RedirectResponse($request->getSchemeAndHttpHost().$request->getBaseUrl().'/'.$path, 301));

            return;
        }

        $request->attributes->add([
            self::PAGE => $resolved->pageId,
            self::LOCALE => $resolved->locale,
            '_locale' => $resolved->locale,
            '_route' => self::ROUTE,
        ]);
        $request->setLocale($resolved->locale);

        if (null !== $this->pageController) {
            $request->attributes->set('_controller', $this->pageController);
        }
    }
}

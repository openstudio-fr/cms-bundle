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

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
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

    /**
     * @param string|null $pageController the controller that renders a page, given to SymfonyServices::configure(); null leaves it to the application
     */
    public function __construct(
        private AddressResolution $resolution,
        private ?string $pageController = null,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || $request->attributes->has('_controller')) {
            return;
        }

        $answer = $this->resolution->resolve($request, $request->getPathInfo(), (string) $request->server->get('QUERY_STRING', ''));

        if (null === $answer) {
            return;
        }

        if (AddressAnswerKind::Redirect === $answer->kind) {
            $event->setResponse(new RedirectResponse((string) $answer->location, 301));

            return;
        }

        $this->serve($request, (int) $answer->pageId, (string) $answer->locale);
    }

    private function serve(Request $request, int $pageId, string $locale): void
    {
        $request->attributes->add([
            self::PAGE => $pageId,
            self::LOCALE => $locale,
            '_locale' => $locale,
            '_route' => self::ROUTE,
        ]);
        $request->setLocale($locale);

        if (null !== $this->pageController) {
            $request->attributes->set('_controller', $this->pageController);
        }
    }
}

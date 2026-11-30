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

namespace OpenStudio\CmsBundle\Vitrine;

use OpenStudio\CmsBundle\Http\ContentSecurityPolicyListener;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Page\CmsPageRenderer;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\IpAllowlist;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Closes the site while it is being worked on.
 *
 * Answering 503 with `Retry-After` is the whole point: a 200 with "back soon" on
 * it gets indexed in place of the real page, and a 404 tells a crawler the page
 * is gone. The back office stays reachable, an administrator who is already
 * logged in browses the site normally, and the addresses on the allow list get
 * through — which is how the work being done can be checked before reopening.
 *
 * The read API of the module (`/api/cms/…`, Symfony hosts) answers a closed site in JSON, `{"status": 503}`, with the
 * same `Retry-After` and `no-store`, and `X-Robots-Tag: noindex` as every answer of that API: a client of an API reads
 * a body it can parse, not the HTML of the stand-in page.
 *
 * Runs before the router on purpose: a URL that does not resolve has to answer
 * 503 as well, not 404.
 *
 * A host that does not know who is signed in before routing (Symfony: the firewall runs after this listener, so
 * `isSignedIn()` is false at this point) has the decision deferred for a request that carries a session: the request
 * is marked here and `onKernelRequestAfterFirewall()` decides, once the firewall has set the token. A request with no
 * session cannot be signed in, so it is decided here as ever. On Thelia the session is read at once and nothing is
 * deferred. The trade-off: a request with a session that asks an address nothing answers gets the 404 of the router
 * (which runs between the two) instead of the 503.
 */
final readonly class MaintenanceListener
{
    /** Set on a request whose decision is left to `onKernelRequestAfterFirewall()`. */
    public const string DEFERRED = '_cms_maintenance_deferred';

    /** The addresses of the read API of the module: a closed site answers them in JSON. */
    private const string READ_API_PREFIX = '/api/cms/';

    /**
     * Paths that are never closed: the back office, because it is where the site
     * is reopened from, and the development tooling.
     *
     * @var list<string>
     */
    private const array ALWAYS_OPEN = ['/admin', '/_wdt', '/_profiler', '/_error', '/_fragment'];

    public function __construct(
        private CmsSettings $settings,
        private IpAllowlist $allowlist,
        private TranslatorInterface $translator,
        private AdministratorAccess $access,
        private PublishedPageRepository $pages,
        private CmsPageRenderer $renderer,
        private Languages $languages,
        private Environment $twig,
        /** Whether the host tells who is signed in before the routing (Thelia); false where the firewall runs after this listener (Symfony). */
        private bool $knowsTheAdministratorBeforeRouting = true,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 40)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        if ($this->isAlwaysOpen($request) || !$this->settings->isMaintenanceActive()) {
            return;
        }

        if ($this->allowlist->contains($this->settings->maintenanceAllowlist(), $request->getClientIp())) {
            return;
        }

        if (!$this->knowsTheAdministratorBeforeRouting && $request->hasPreviousSession()) {
            $request->attributes->set(self::DEFERRED, true);

            return;
        }

        // An administrator already signed in sees the site as it is: they are
        // the one working on it.
        if ($this->access->isSignedIn()) {
            return;
        }

        $this->close($event);
    }

    /** Takes the request marked by `onKernelRequest()`, now that the firewall has said who is signed in. */
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
    public function onKernelRequestAfterFirewall(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || true !== $event->getRequest()->attributes->get(self::DEFERRED)) {
            return;
        }

        if ($this->access->isSignedIn() && $this->holdsACmsRight()) {
            return;
        }

        $this->close($event);
    }

    /** An administrator of the CMS: a user with a read right on at least one section (a customer account of the host has none). */
    private function holdsACmsRight(): bool
    {
        foreach (CmsResources::all() as $right) {
            if ($this->access->isGranted($right, AccessLevel::View)) {
                return true;
            }
        }

        return false;
    }

    private function close(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if ($this->isReadApi($request)) {
            $event->setResponse($this->closedApiResponse());

            return;
        }

        ContentSecurityPolicyListener::mark($request);
        $event->setResponse($this->closedResponse());
    }

    private function isAlwaysOpen(Request $request): bool
    {
        $path = $request->getPathInfo();

        foreach (self::ALWAYS_OPEN as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    private function isReadApi(Request $request): bool
    {
        return str_starts_with($request->getPathInfo(), self::READ_API_PREFIX);
    }

    private function closedApiResponse(): Response
    {
        $response = new JsonResponse(['status' => Response::HTTP_SERVICE_UNAVAILABLE], Response::HTTP_SERVICE_UNAVAILABLE);

        $response->headers->set('Retry-After', (string) CmsSettings::RETRY_AFTER);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    private function closedResponse(): Response
    {
        $response = new Response($this->body(), Response::HTTP_SERVICE_UNAVAILABLE);

        $response->headers->set('Retry-After', (string) CmsSettings::RETRY_AFTER);
        // Never store a closed site: a cache holding this page keeps serving it
        // after the site reopens.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function body(): string
    {
        $pageId = $this->settings->maintenancePageId();

        if (null !== $pageId) {
            $locale = $this->languages->visitor()->locale;
            $page = $this->pages->find($pageId, $locale);

            if (null !== $page) {
                try {
                    return $this->renderer->render($page);
                } catch (\Throwable) {
                    // The theme is part of what may be broken while the site is
                    // closed, so a failure here falls through to the plain page
                    // below rather than turning a 503 into a 500.
                }
            }
        }

        $minutes = (int) round(CmsSettings::RETRY_AFTER / 60);

        // Translated here rather than by a Twig filter in the template: the
        // filter follows the locale Symfony resolved for the request, and a
        // front-office page follows the language the visitor is reading the
        // site in. On this page the two are rarely the same, since the request
        // never reached the router.
        return $this->twig->render('@TheliaCMSModule/front/maintenance.html.twig', [
            'locale' => $this->languages->visitor()->locale,
            'title' => $this->translator->trans('The site is closed for maintenance', [], TranslationDomain::NAME),
            'message' => str_replace(
                '%minutes%',
                (string) $minutes,
                $this->translator->trans('Please come back in about %minutes% minutes.', [], TranslationDomain::NAME),
            ),
        ]);
    }
}

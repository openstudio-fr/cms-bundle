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

namespace TheliaCMS\Security;

use OpenStudio\CmsBundle\Page\Admin\LinkedPageKind;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Security\ForgedWriteException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Guards every route under `/admin/cms`, including the ones imported from the
 * page builder bundle.
 *
 * There is no Symfony firewall on `/admin` in Thelia (the `access_control`
 * section of security.yaml is commented out), so an admin route is only as
 * protected as the check its own controller performs — and the bundle's
 * controllers perform none by design. A listener on the whole prefix means a
 * new route can never ship unguarded by omission.
 *
 * The same goes for the token of the back office: every request that is not a
 * read (POST, PUT, PATCH, DELETE) must carry it, in the `_token` field of the
 * body or in the `X-CSRF-Token` header, the way the core and the back-office
 * theme send it.
 *
 * A visitor who is not logged in and opens a screen in the browser is sent to
 * the login of the back office, which brings them back to the screen, as the
 * screens of the core do. A script, a write or an administrator without the
 * right gets the 403.
 */
final readonly class CmsAdminGuard
{
    private const string PREFIX = '/admin/cms';

    /**
     * Section of the CMS a URL belongs to. Anything not listed falls back to
     * the page resource, so a route added later is guarded by default rather
     * than left open.
     *
     * @var array<string, string>
     */
    private const SECTION_RESOURCES = [
        'pages' => CmsResources::PAGE,
        // The documents of the catalogue items are written like pages.
        'catalogue' => CmsResources::PAGE,
        // Tags label pages: whoever may edit a page may manage its labels.
        'tags' => CmsResources::PAGE,
        'zones' => CmsResources::PAGE,
        'menus' => CmsResources::MENU,
        'forms' => CmsResources::FORM,
        'media' => CmsResources::MEDIA,
        'settings' => CmsResources::SETTINGS,
        // The skills steer every page the generator writes: a setting of the
        // site by another name.
        'skills' => CmsResources::SETTINGS,
        // So does putting a component away.
        'components' => CmsResources::SETTINGS,
        'custom-code' => CmsResources::CUSTOM_CODE,
        // What the module does, told to whoever edits the pages.
        'documentation' => CmsResources::PAGE,
        // Pasting a script tag onto every page of the site is the custom-code
        // permission by any other name, so it is guarded as such.
        'scripts' => CmsResources::CUSTOM_CODE,
    ];

    /**
     * Screens kept out of the back office: the third-party scripts. What they
     * configure keeps applying (the saved snippets are still written into the
     * pages, and the custom-code permission still governs free HTML in a
     * page); only the screen is closed, to everybody, so it answers 404 rather
     * than a 403 that would say it exists.
     *
     * @var list<string>
     */
    private const array HIDDEN_PREFIXES = ['/admin/cms/scripts'];

    public function __construct(
        private AdministratorAccess $access,
    ) {
    }

    #[AsEventListener(event: KernelEvents::CONTROLLER, priority: 128)]
    public function onKernelController(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        // Decoded, as the router reads it: compared as the client wrote it,
        // `/admin/c%6Ds/forms` would reach the forms without starting with the
        // prefix.
        $path = rawurldecode($event->getRequest()->getPathInfo());

        if (self::PREFIX !== $path && !str_starts_with($path, self::PREFIX.'/')) {
            return;
        }

        foreach (self::HIDDEN_PREFIXES as $hidden) {
            if ($hidden === $path || str_starts_with($path, $hidden.'/')) {
                throw new NotFoundHttpException();
            }
        }

        if (!$this->access->isSignedIn()) {
            if (self::opensAScreen($event->getRequest())) {
                $login = $this->access->signInUrl($event->getRequest());
                $event->setController(static fn (): RedirectResponse => new RedirectResponse($login));

                return;
            }

            throw new AccessDeniedHttpException('Administrator authentication is required.');
        }

        // Read access is the floor; the controller performing a write checks
        // CREATE/UPDATE/DELETE on the same resource.
        if (!$this->mayRead($path)) {
            throw new AccessDeniedHttpException('You are not allowed to access the CMS section.');
        }

        if (!$event->getRequest()->isMethodSafe() && !$this->access->isWriteGenuine($event->getRequest())) {
            throw new ForgedWriteException();
        }
    }

    /**
     * A page the browser navigates to: read with GET, asking for HTML, not sent
     * by a script. The scripts of the screens ask for JSON or send
     * `X-Requested-With`, and a redirect would hand them the login page.
     */
    private static function opensAScreen(Request $request): bool
    {
        return \in_array($request->getMethod(), ['GET', 'HEAD'], true)
            && !$request->isXmlHttpRequest()
            && \in_array('text/html', $request->getAcceptableContentTypes(), true);
    }

    /**
     * Read access to one of the resources the path answers to.
     */
    private function mayRead(string $path): bool
    {
        foreach ($this->resourcesFor($path) as $resource) {
            if ($this->access->isGranted($resource, AccessLevel::View)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The sources a picker reads (`partials/sources/…`, the titles of the
     * pages, products, categories, contents, folders, menus and forms an editor
     * picks from) serve the screens of several sections: the targets of a
     * menu, the parent of a page, the 404 page of the settings, the privacy
     * page of a form. Whoever may open one of those screens may read them.
     *
     * @return list<string>
     */
    private function resourcesFor(string $path): array
    {
        $segments = explode('/', trim(substr($path, \strlen(self::PREFIX)), '/'));

        if ('partials' === $segments[0] && 'sources' === ($segments[1] ?? null)) {
            return [CmsResources::PAGE, CmsResources::MENU, CmsResources::FORM, CmsResources::SETTINGS];
        }

        return [$this->resourceFor($path)];
    }

    private function resourceFor(string $path): string
    {
        $segments = explode('/', trim(substr($path, \strlen(self::PREFIX)), '/'));
        $section = $segments[0];

        // The answers of a form (`forms/{id}/submissions…`) are personal data:
        // building the forms does not open them.
        if ('forms' === $section && 'submissions' === ($segments[2] ?? null)) {
            return CmsResources::FORM_ANSWERS;
        }

        // The pages behind a number are asked of one route whatever the
        // element: it answers to the resource of the screen showing the number.
        if ('linked-pages' === $section) {
            return LinkedPageKind::tryFrom($segments[1] ?? '')?->resource() ?? CmsResources::PAGE;
        }

        return self::SECTION_RESOURCES[$section] ?? CmsResources::PAGE;
    }
}

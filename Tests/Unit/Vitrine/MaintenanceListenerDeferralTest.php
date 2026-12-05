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

namespace OpenStudio\CmsBundle\Tests\Unit\Vitrine;

use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\CmsPageRenderer;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\IpAllowlist;
use OpenStudio\CmsBundle\Tests\Support\InMemoryAdministratorAccess;
use OpenStudio\CmsBundle\Tests\Support\InMemorySettingStore;
use OpenStudio\CmsBundle\Vitrine\MaintenanceListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * Who decides, and when, on a closed site. The requests go to the read API, whose 503 is JSON, so no page is drawn.
 */
final class MaintenanceListenerDeferralTest extends TestCase
{
    private const string API = '/api/cms/menus/footer';

    public function testAHostThatKnowsTheAdministratorDecidesAtOnceAndDefersNothing(): void
    {
        $listener = $this->listener(true, new InMemoryAdministratorAccess());
        $event = $this->event($this->request(true));

        $listener->onKernelRequest($event);

        self::assertSame(503, $event->getResponse()?->getStatusCode());
        self::assertFalse($event->getRequest()->attributes->has(MaintenanceListener::DEFERRED));
    }

    public function testAHostThatKnowsTheAdministratorLetsASignedInOneThroughAtOnce(): void
    {
        $listener = $this->listener(true, new InMemoryAdministratorAccess(1));
        $event = $this->event($this->request(true));

        $listener->onKernelRequest($event);

        self::assertNull($event->getResponse());
        self::assertFalse($event->getRequest()->attributes->has(MaintenanceListener::DEFERRED));
    }

    public function testAHostThatDoesNotKnowYetDefersARequestThatCarriesASession(): void
    {
        $listener = $this->listener(false, new InMemoryAdministratorAccess());
        $event = $this->event($this->request(true));

        $listener->onKernelRequest($event);

        self::assertNull($event->getResponse());
        self::assertTrue($event->getRequest()->attributes->get(MaintenanceListener::DEFERRED));
    }

    public function testAHostThatDoesNotKnowYetDecidesARequestWithNoSessionAtOnce(): void
    {
        $listener = $this->listener(false, new InMemoryAdministratorAccess());
        $event = $this->event($this->request(false));

        $listener->onKernelRequest($event);

        self::assertSame(503, $event->getResponse()?->getStatusCode());
        self::assertFalse($event->getRequest()->attributes->has(MaintenanceListener::DEFERRED));
    }

    public function testTheSecondMethodLetsAnAdministratorOfTheCmsThrough(): void
    {
        $listener = $this->listener(false, new InMemoryAdministratorAccess(1, [CmsResources::MEDIA => [AccessLevel::View]]));
        $event = $this->event($this->deferred());

        $listener->onKernelRequestAfterFirewall($event);

        self::assertNull($event->getResponse());
    }

    public function testTheSecondMethodClosesTheSiteToASignedInAccountWithNoCmsRight(): void
    {
        $listener = $this->listener(false, new InMemoryAdministratorAccess(1));
        $event = $this->event($this->deferred());

        $listener->onKernelRequestAfterFirewall($event);

        self::assertSame(503, $event->getResponse()?->getStatusCode());
    }

    public function testTheSecondMethodClosesTheSiteToASignedInAccountThatMayOnlyWrite(): void
    {
        $listener = $this->listener(false, new InMemoryAdministratorAccess(1, [CmsResources::PAGE => [AccessLevel::Update]]));
        $event = $this->event($this->deferred());

        $listener->onKernelRequestAfterFirewall($event);

        self::assertSame(503, $event->getResponse()?->getStatusCode());
    }

    public function testTheSecondMethodClosesTheSiteToAVisitorInJsonOnTheApi(): void
    {
        $listener = $this->listener(false, new InMemoryAdministratorAccess());
        $event = $this->event($this->deferred());

        $listener->onKernelRequestAfterFirewall($event);

        $response = $event->getResponse();
        self::assertSame(503, $response?->getStatusCode());
        self::assertSame('{"status":503}', $response->getContent());
        self::assertSame((string) CmsSettings::RETRY_AFTER, $response->headers->get('Retry-After'));
        self::assertSame('noindex', $response->headers->get('X-Robots-Tag'));
    }

    public function testTheSecondMethodLeavesARequestThatWasNotDeferredAlone(): void
    {
        $listener = $this->listener(false, new InMemoryAdministratorAccess());
        $event = $this->event($this->request(true));

        $listener->onKernelRequestAfterFirewall($event);

        self::assertNull($event->getResponse());
    }

    public function testTheSecondMethodLeavesASubRequestAlone(): void
    {
        $listener = $this->listener(false, new InMemoryAdministratorAccess());
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $this->deferred(), HttpKernelInterface::SUB_REQUEST);

        $listener->onKernelRequestAfterFirewall($event);

        self::assertNull($event->getResponse());
    }

    private function deferred(): Request
    {
        $request = $this->request(true);
        $request->attributes->set(MaintenanceListener::DEFERRED, true);

        return $request;
    }

    private function request(bool $withSession): Request
    {
        $request = Request::create(self::API);

        if ($withSession) {
            $session = new Session(new MockArraySessionStorage());
            $request->setSession($session);
            $request->cookies->set($session->getName(), 'a-session');
        }

        return $request;
    }

    private function event(Request $request): RequestEvent
    {
        return new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
    }

    private function listener(bool $knowsTheAdministrator, InMemoryAdministratorAccess $access): MaintenanceListener
    {
        $store = new InMemorySettingStore();
        $store->set(CmsSettings::MAINTENANCE_ACTIVE, '1');

        return new MaintenanceListener(
            new CmsSettings($store),
            new IpAllowlist(),
            $this->createStub(TranslatorInterface::class),
            $access,
            (new \ReflectionClass(PublishedPageRepository::class))->newInstanceWithoutConstructor(),
            (new \ReflectionClass(CmsPageRenderer::class))->newInstanceWithoutConstructor(),
            $this->createStub(Languages::class),
            new Environment(new ArrayLoader()),
            $knowsTheAdministrator,
        );
    }
}

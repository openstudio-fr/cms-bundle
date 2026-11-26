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

namespace App\Tests\Http;

use OpenStudio\CmsBundle\Http\PageCacheListener;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Vitrine\MaintenanceListener;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Two listeners of the core became active on this host with the move of the
 * public output: `PageCacheListener` (cache headers of a page of the module,
 * the answer of a closed site) and `MaintenanceListener` (the 503 of a closed
 * site). With the site open, and no page of the module on the way, an
 * ordinary answer of the application is what it was.
 */
final class MovedListenersTest extends WebTestCase
{
    protected function tearDown(): void
    {
        self::getContainer()->get('test.'.SettingStore::class)->delete(CmsSettings::MAINTENANCE_ACTIVE);
        parent::tearDown();
    }

    public function testBothListenersAreOnTheDispatcher(): void
    {
        $client = static::createClient();
        $dispatcher = $client->getContainer()->get('event_dispatcher');

        self::assertNotNull($this->listener($dispatcher, KernelEvents::RESPONSE, PageCacheListener::class));
        self::assertNotNull($this->listener($dispatcher, KernelEvents::REQUEST, MaintenanceListener::class));
    }

    public function testAnOrdinaryAnswerIsTheSameWithAndWithoutThem(): void
    {
        $with = static::createClient();
        $with->request('GET', '/login');
        $answered = [$with->getResponse()->getStatusCode(), $this->cacheControl($with), $with->getResponse()->headers->has('Retry-After'), $with->getResponse()->headers->has('Cache-Tag')];
        self::ensureKernelShutdown();

        $without = static::createClient();
        $dispatcher = $without->getContainer()->get('event_dispatcher');
        $dispatcher->removeListener(KernelEvents::RESPONSE, $this->listener($dispatcher, KernelEvents::RESPONSE, PageCacheListener::class) ?? throw new \LogicException('absent'));
        $dispatcher->removeListener(KernelEvents::REQUEST, $this->listener($dispatcher, KernelEvents::REQUEST, MaintenanceListener::class) ?? throw new \LogicException('absent'));
        $without->request('GET', '/login');

        self::assertSame(200, $answered[0]);
        self::assertSame([200, $this->cacheControl($without), false, false], $answered);
    }

    /**
     * Called by hand: the closed answer goes on through `kernel.response`, where the policy of
     * content security names the route `cms.csp_report`, which belongs to the routes of the
     * serving (lot 5E): an HTTP request of a closed site is not drawn on this host yet.
     */
    public function testAClosedSiteAnswers503ToAVisitorWithNoStore(): void
    {
        $client = static::createClient();
        $container = $client->getContainer();
        $container->get('test.'.SettingStore::class)->set(CmsSettings::MAINTENANCE_ACTIVE, '1');
        $event = new RequestEvent($client->getKernel(), Request::create('/some-page'), HttpKernelInterface::MAIN_REQUEST);

        $container->get('test.'.MaintenanceListener::class)->onKernelRequest($event);

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame(503, $response->getStatusCode());
        self::assertTrue($response->headers->has('Retry-After'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertStringContainsString('<title>', (string) $response->getContent());
    }

    public function testTheAdminAndTheToolingStayOpenWhileTheSiteIsClosed(): void
    {
        $client = static::createClient();
        $container = $client->getContainer();
        $container->get('test.'.SettingStore::class)->set(CmsSettings::MAINTENANCE_ACTIVE, '1');

        foreach (['/admin/pages', '/_profiler', '/_error/404'] as $path) {
            $event = new RequestEvent($client->getKernel(), Request::create($path), HttpKernelInterface::MAIN_REQUEST);
            $container->get('test.'.MaintenanceListener::class)->onKernelRequest($event);

            self::assertNull($event->getResponse(), $path);
        }
    }

    public function testTheAnswerOfAClosedSiteIsNeverStoredBySomeoneElse(): void
    {
        $client = static::createClient();
        $container = $client->getContainer();
        $container->get('test.'.SettingStore::class)->set(CmsSettings::MAINTENANCE_ACTIVE, '1');
        $response = new Response('a page');
        $response->headers->set('Cache-Control', 'public, s-maxage=600');

        $container->get('test.'.PageCacheListener::class)->onKernelResponse(new ResponseEvent($client->getKernel(), Request::create('/some-page'), HttpKernelInterface::MAIN_REQUEST, $response));

        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    private function cacheControl(KernelBrowser $client): string
    {
        return (string) $client->getResponse()->headers->get('Cache-Control');
    }

    private function listener(EventDispatcherInterface $dispatcher, string $event, string $class): ?array
    {
        foreach ($dispatcher->getListeners($event) as $listener) {
            if (\is_array($listener) && $listener[0] instanceof $class) {
                return $listener;
            }
        }

        return null;
    }
}

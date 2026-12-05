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

namespace App\Tests\Bundle;

use App\Kernel;
use App\Tests\Support\HandWiredKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\RouterInterface;
use Twig\Environment;

/**
 * The three methods a host called before the bundle class, `CoreServices::configure()`, `SymfonyServices::configure()` and
 * `SymfonyRoutes::configure()`, stay public and work as before: a kernel that registers no bundle and calls them by hand
 * starts, its container is valid, it answers a request, and its routes are the ones the bundle imports.
 */
final class HandWiredKernelTest extends TestCase
{
    public function testAKernelThatCallsTheThreeMethodsByHandStartsAndItsContainerIsValid(): void
    {
        $kernel = new HandWiredKernel('test', true);
        $kernel->boot();

        try {
            self::assertArrayNotHasKey('OpenStudioCmsBundle', $kernel->getBundles(), 'The host registers no bundle.');

            $application = new Application($kernel);
            $application->setAutoExit(false);
            $tester = new ApplicationTester($application);

            self::assertSame(0, $tester->run(['command' => 'lint:container']), $tester->getDisplay());
        } finally {
            $kernel->shutdown();
        }
    }

    public function testAKernelThatCallsTheThreeMethodsByHandAnswersARequestOfTheBundle(): void
    {
        $kernel = new HandWiredKernel('test', true);

        try {
            $response = $kernel->handle(Request::create('/api/cms/menus/main', 'GET', ['locale' => 'en_US']));

            // The route exists (a menu that is not there is a 404 of the API, not a route that is not found).
            self::assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'), (string) $response->getContent());
            self::assertSame('noindex', $response->headers->get('X-Robots-Tag'));
        } finally {
            $kernel->shutdown();
        }
    }

    public function testTheTemplatesOfTheCoreResolveUnderTheirNamespaceByTheBundleLoaderAlone(): void
    {
        $kernel = new HandWiredKernel('test', true);
        $kernel->boot();

        try {
            self::assertArrayNotHasKey('OpenStudioCmsBundle', $kernel->getBundles(), 'The host registers no bundle.');

            $twig = $kernel->getContainer()->get('test.service_container')->get('twig');
            \assert($twig instanceof Environment);
            self::assertTrue($twig->getLoader()->exists('@OpenStudioCms/front/consent.html.twig'), 'ThemeLoader gives the namespace.');
        } finally {
            $kernel->shutdown();
        }
    }

    public function testTheRoutesOfAKernelThatCallsTheMethodsByHandAreTheOnesTheBundleImports(): void
    {
        self::assertEquals($this->routeNamesOf(new HandWiredKernel('test', true)), $this->routeNamesOf(new Kernel('test', true)));
    }

    /**
     * @return list<string>
     */
    private function routeNamesOf(KernelInterface $kernel): array
    {
        $kernel->boot();

        try {
            $router = $kernel->getContainer()->get('router');
            \assert($router instanceof RouterInterface);
            $names = array_keys($router->getRouteCollection()->all());
        } finally {
            $kernel->shutdown();
        }

        sort($names);

        self::assertContains('cms.api.page', $names);
        self::assertContains('openstudio_cms_media_image', $names);
        self::assertContains('admin.cms.tags.list', $names);

        return $names;
    }
}

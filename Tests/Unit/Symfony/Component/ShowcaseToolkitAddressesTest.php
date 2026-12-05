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

namespace OpenStudio\CmsBundle\Tests\Unit\Symfony\Component;

use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Symfony\Component\ShowcaseToolkitAddresses;
use OpenStudio\UxShowcaseBundle\Access\ShowcaseAccessInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The showcase as the toolkit of a Symfony host, each case where it gives no link: the showcase answers 404 to a request
 * it refuses, and a link to a route the host has not imported, or to a name it cannot hold, would lead nowhere.
 */
final class ShowcaseToolkitAddressesTest extends TestCase
{
    public function testARequestTheShowcaseLetsThroughGetsItsIndexAndThePageOfAComponentInTheLibraryOfTheCms(): void
    {
        $toolkit = new ShowcaseToolkitAddresses(self::urls(self::showcaseRoutes()), self::requestInHand(), self::access(true));

        self::assertSame('/_showcase/', $toolkit->url());
        self::assertSame('/_showcase/cms/cms:richtext', $toolkit->component(RichTextSection::NAME));
    }

    public function testARequestTheShowcaseRefusesGetsNoLink(): void
    {
        $toolkit = new ShowcaseToolkitAddresses(self::urls(self::showcaseRoutes()), self::requestInHand(), self::access(false));

        self::assertNull($toolkit->url());
        self::assertNull($toolkit->component(RichTextSection::NAME));
    }

    public function testWithoutTheBundleOfTheShowcaseInThisEnvironmentThereIsNoLink(): void
    {
        $toolkit = new ShowcaseToolkitAddresses(self::urls(self::showcaseRoutes()), self::requestInHand());

        self::assertNull($toolkit->url(), 'No access service: the bundle is installed but not registered.');
        self::assertNull($toolkit->component(RichTextSection::NAME));
    }

    public function testWithoutARequestInHandThereIsNoLink(): void
    {
        $toolkit = new ShowcaseToolkitAddresses(self::urls(self::showcaseRoutes()), new RequestStack(), self::access(true));

        self::assertNull($toolkit->url());
        self::assertNull($toolkit->component(RichTextSection::NAME));
    }

    public function testAHostThatHasNotImportedTheRoutesOfTheShowcaseGetsNoLinkAndNoError(): void
    {
        $toolkit = new ShowcaseToolkitAddresses(self::urls(new RouteCollection()), self::requestInHand(), self::access(true));

        self::assertNull($toolkit->url());
        self::assertNull($toolkit->component(RichTextSection::NAME));
    }

    public function testANameTheShowcaseCannotHoldHasNoLinkEvenWhereItsRouteWouldBuildOne(): void
    {
        $toolkit = new ShowcaseToolkitAddresses(self::urls(self::showcaseRoutes()), self::requestInHand(), self::access(true));

        self::assertNull($toolkit->component('a name with spaces'));
        self::assertNull($toolkit->component('Site:'.str_repeat('a', 200)));
    }

    /**
     * The two routes the toolkit links to, without the requirements of the showcase: the route would build any address.
     */
    private static function showcaseRoutes(): RouteCollection
    {
        $routes = new RouteCollection();
        $routes->add('ux_showcase_index', new Route('/_showcase/'));
        $routes->add('ux_showcase_component', new Route('/_showcase/{library}/{component}'));

        return $routes;
    }

    private static function urls(RouteCollection $routes): UrlGenerator
    {
        return new UrlGenerator($routes, new RequestContext());
    }

    private static function requestInHand(): RequestStack
    {
        $requests = new RequestStack();
        $requests->push(Request::create('/admin/cms/components'));

        return $requests;
    }

    private static function access(bool $granted): ShowcaseAccessInterface
    {
        return new readonly class($granted) implements ShowcaseAccessInterface {
            public function __construct(private bool $granted)
            {
            }

            public function isGranted(Request $request): bool
            {
                return $this->granted;
            }
        };
    }
}

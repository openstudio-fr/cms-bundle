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

namespace App\Tests\Address;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\Holding;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Symfony\Address\ConfiguredPageUrls;
use OpenStudio\CmsBundle\Symfony\Address\DbalPageAddresses;
use OpenStudio\CmsBundle\Symfony\Locale\ConfiguredLanguages;
use OpenStudio\CmsBundle\Symfony\Settings\ConfiguredHostValues;
use OpenStudio\CmsBundle\Symfony\Settings\SiteConfiguration;
use OpenStudio\CmsBundle\Tests\Contract\Address\PageAddressesContract;
use OpenStudio\CmsBundle\Tests\Contract\Address\PageUrlsContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

/**
 * The addresses of the pages on a Symfony application: rows of `cms_address`,
 * the routes of the application being its other objects.
 */
final class DbalPageAddressesTest extends KernelTestCase
{
    use PageAddressesContract;
    use PageUrlsContract;

    private RouteCollection $routes;

    private int $lastPage = 0;

    protected function setUp(): void
    {
        $this->routes = new RouteCollection();
    }

    public function testTheRoutesOfTheApplicationAreItsOtherObjects(): void
    {
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(DbalPageAddresses::class, $addresses);

        // As src/Kernel.php declares them.
        self::assertSame(Holding::OtherObject, $addresses->holder('login')->holding);
        self::assertSame(Holding::OtherObject, $addresses->holder('logout')->holding, 'A route on GET only answers there too.');
        self::assertSame(Holding::Nobody, $addresses->holder('login/more')->holding);
    }

    public function testARouteThatTakesEveryPathIsNotAnObject(): void
    {
        $addresses = $this->addresses();
        $this->routes->add('catch_all', new Route('/{anything}', requirements: ['anything' => '.+']));
        $this->routes->add('blog', new Route('/{_locale}/blog'));

        self::assertSame(Holding::Nobody, $addresses->holder('a-propos')->holding);
        self::assertSame(Holding::OtherObject, $addresses->holder('fr/blog')->holding);
    }

    public function testWithNoAddressOfTheSiteConfiguredNoUrlIsMadeUp(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'a-propos');

        self::assertNull($this->servedAt('', [new Language('fr_FR', 'fr', 'Français')], $addresses)->url($page, 'fr_FR'));
    }

    public function testTheApplicationGivesTheUrlsOfItsPagesThroughTheContainer(): void
    {
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);
        $addresses->removeOfAllPages();
        $addresses->write(7, 'en_US', 'about');

        $urls = self::getContainer()->get('test.'.PageUrls::class);
        self::assertInstanceOf(PageUrls::class, $urls);

        // The address of the site src/Kernel.php configures.
        self::assertSame('https://demo.example/about', $urls->url(7, 'en_US'));
        $addresses->removeOfAllPages();
    }

    public function testThePathIsTheStoredAddressRootedAndEmptyWhenThereIsNone(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'atelier/a-propos');
        $urls = $this->servedAt('https://atelier-lune.example', [new Language('fr_FR', 'fr', 'Français'), new Language('en_US', 'en', 'English')], $addresses);

        self::assertSame('/atelier/a-propos', $urls->path($page, 'fr_FR'));
        self::assertSame('', $urls->path($page, 'en_US'));
    }

    protected function addresses(): PageAddresses
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('DELETE FROM '.DbalPageAddresses::TABLE);

        return new DbalPageAddresses($connection, $this->router());
    }

    protected function aPage(): int
    {
        return ++$this->lastPage;
    }

    protected function heldByAnotherObject(string $address): void
    {
        $this->routes->add('route_'.\count($this->routes), new Route('/'.$address));
    }

    protected function servedAt(string $siteUrl, array $languages, PageAddresses $addresses): PageUrls
    {
        $configured = [];

        foreach ($languages as $language) {
            $configured[] = ['locale' => $language->locale, 'code' => $language->code, 'title' => $language->title, 'domain' => $language->domain, 'active' => $language->active];
        }

        $site = new SiteConfiguration(siteUrl: $siteUrl, languages: $configured);

        return new ConfiguredPageUrls($addresses, new ConfiguredLanguages($site, new RequestStack()), new ConfiguredHostValues($site));
    }

    /** The routes of the test, read again at each match: a route added later counts. */
    private function router(): RouterInterface
    {
        $routes = $this->routes;

        return new class($routes) implements RouterInterface {
            private RequestContext $context;

            public function __construct(
                private readonly RouteCollection $routes,
            ) {
                $this->context = new RequestContext();
            }

            public function match(string $pathinfo): array
            {
                return (new UrlMatcher($this->routes, $this->context))->match($pathinfo);
            }

            public function getRouteCollection(): RouteCollection
            {
                return $this->routes;
            }

            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                throw new \LogicException('Not asked by the store.');
            }

            public function setContext(RequestContext $context): void
            {
                $this->context = $context;
            }

            public function getContext(): RequestContext
            {
                return $this->context;
            }
        };
    }
}

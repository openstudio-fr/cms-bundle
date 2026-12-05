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

namespace OpenStudio\CmsBundle\Symfony\Routing;

use OpenStudio\CmsBundle\Symfony\SymfonyRoutes;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RouteCollection;

/**
 * Every route of the bundle behind one import, `$routes->import('.', 'openstudio_cms')`: the routes `SymfonyRoutes::configure()`
 * adds, which stays what the hosts that call it by hand use (and what runs here).
 *
 * A loader rather than a routes file at the root of the repository: it names no path (the Thelia module keeps its own `Config/`
 * folder in that root, and a `config/` beside it would be one folder on a case-insensitive file system), and the host needs
 * nothing but the type.
 */
final class BundleRoutes extends Loader
{
    /** The type a host imports the routes of the bundle under. */
    public const string TYPE = 'openstudio_cms';

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();
        $loader = new PhpFileLoader(new FileLocator(), $this->env);
        $loader->setResolver($this->getResolver());

        SymfonyRoutes::configure(new RoutingConfigurator($routes, $loader, __FILE__, basename(__FILE__), $this->env));

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return self::TYPE === $type;
    }
}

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

namespace OpenStudio\CmsBundle\Showcase;

use OpenStudio\UxShowcaseBundle\Library\ComponentLibraryInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;

/**
 * The services of the component showcase library, for any host.
 *
 * Registered only when the showcase (`openstudio/ux-showcase-bundle`, a suggestion of the bundle) is installed, and
 * excluded from the load of CoreServices: its classes implement the interfaces of the showcase, which a host without it
 * does not have (reading one would be a fatal error).
 */
final class ShowcaseServices
{
    public static function configure(ServicesConfigurator $services): void
    {
        if (!interface_exists(ComponentLibraryInterface::class)) {
            return;
        }

        // The library is autoconfigured (the tag of the showcase); the provider is not, whatever the defaults of the host say: a
        // provider that is a tagged service feeds every library, and the library, which already hands it over, lists every
        // example twice (the showcase refuses that).
        $services->set(CmsExampleProvider::class)
            ->autowire(true)
            ->autoconfigure(false);
        $services->set(CmsComponentLibrary::class)
            ->autowire(true)
            ->autoconfigure(true);
        $services->set(ShowcaseFrameRuntime::class)
            ->autowire(true)
            ->autoconfigure(true);
        $services->set(ShowcaseTwigExtension::class)
            ->autoconfigure(true);
    }
}

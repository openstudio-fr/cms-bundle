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

namespace OpenStudio\CmsBundle\Symfony;

use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Symfony\Security\SymfonyAdministratorAccess;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;

/**
 * The services of the Symfony adapter, loaded by a Symfony application after
 * CoreServices: they answer the ports of the core from Symfony Security and
 * from tables of the bundle. A Thelia host never loads them.
 */
final class SymfonyServices
{
    /**
     * @param string $signInRoute the route of the sign-in screen of the host, told where to send the administrator back
     */
    public static function configure(ServicesConfigurator $services, string $signInRoute): void
    {
        $services->load(__NAMESPACE__.'\\', __DIR__)
            ->exclude([
                __FILE__,
                // Names, not a service.
                __DIR__.'/Security/CmsAttributes.php',
            ])
            ->autowire(true)
            ->autoconfigure(true);

        $services->set(SymfonyAdministratorAccess::class)
            ->autowire(true)
            ->arg('$signInRoute', $signInRoute);

        $services->alias(AdministratorAccess::class, SymfonyAdministratorAccess::class);
    }
}

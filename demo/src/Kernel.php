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

namespace App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use OpenStudio\CmsBundle\CoreServices;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * A Symfony application with Doctrine and no Thelia, that loads the services of the core the way
 * the Thelia module does. Its cache and logs go to the temporary directory, out of the repository.
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new DoctrineBundle();
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__);
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/openstudio-cms-demo/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/openstudio-cms-demo/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->parameters()->set('env(DATABASE_URL)', 'mysql://demo:demo@127.0.0.1:3306/demo?serverVersion=10.11.0-MariaDB');

        $container->extension('framework', [
            'secret' => 'demo',
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'translator' => ['default_path' => '%kernel.project_dir%/translations'],
            'form' => true,
        ]);
        $container->extension('twig', []);
        $container->extension('doctrine', [
            'dbal' => ['url' => '%env(DATABASE_URL)%'],
            'orm' => [],
        ]);

        $services = $container->services();
        $services->defaults()->autowire()->autoconfigure();
        CoreServices::configure($services);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
    }
}

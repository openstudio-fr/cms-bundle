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

namespace App\Tests\Support;

use App\Controller\SignInController;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Liip\ImagineBundle\LiipImagineBundle;
use OpenStudio\CmsBundle\CoreServices;
use OpenStudio\CmsBundle\Symfony\Settings\SiteConfiguration;
use OpenStudio\CmsBundle\Symfony\SymfonyRoutes;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use OpenStudio\UxShowcaseBundle\OpenStudioUxShowcaseBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * A host as the ones that existed before the bundle class: it registers no `OpenStudioCmsBundle`, calls `CoreServices::configure()`,
 * `SymfonyServices::configure()` and `SymfonyRoutes::configure()` from its kernel and sets the parameters itself. Those three
 * methods stay public until the pre-release (step 8D), for the Phoenix bridge and the hosts that call them: a test boots this kernel
 * (`HandWiredKernelTest`).
 */
final class HandWiredKernel extends BaseKernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new DoctrineBundle();
        yield new SecurityBundle();
        yield new LiipImagineBundle();
        yield new TwigComponentBundle();
        yield new OpenStudioUxShowcaseBundle();
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__, 2);
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/openstudio-cms-demo/cache/hand-wired-'.$this->environment;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/openstudio-cms-demo/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->parameters()->set('env(DATABASE_URL)', 'mysql://demo:demo@127.0.0.1:3306/demo?serverVersion=10.11.0-MariaDB');
        $container->parameters()->set(SymfonyServices::MEDIA_DIRECTORY, sys_get_temp_dir().'/openstudio-cms-demo/hand-wired-media');
        $container->parameters()->set(SymfonyServices::THEME_DIRECTORIES, [\dirname(__DIR__, 3).'/templates/default-theme']);

        $container->extension('framework', [
            'secret' => 'hand-wired',
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'disallow_search_engine_index' => false,
            'form' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection' => true,
            'test' => true,
        ]);
        $container->extension('liip_imagine', ['driver' => 'gd']);
        $container->extension('doctrine', ['dbal' => ['url' => '%env(DATABASE_URL)%'], 'orm' => []]);
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['demo' => ['memory' => ['users' => ['admin' => ['password' => 'admin', 'roles' => ['ROLE_CMS_ADMIN']]]]]],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'demo', 'form_login' => ['login_path' => 'app_login', 'check_path' => 'app_login']]],
        ]);
        $container->extension('ux_showcase', ['access' => ['role' => 'ROLE_CMS_ADMIN']]);
        // What the recipe of symfony/ux-twig-component writes: optional on UX 2, required from UX 3.
        $container->extension('twig_component', [
            'anonymous_template_directory' => 'components/',
            'defaults' => ['App\\Twig\\Components\\' => 'components/'],
        ]);

        $services = $container->services();
        $services->defaults()->autowire()->autoconfigure();
        CoreServices::configure($services);
        SymfonyServices::configure($services, 'app_login', new SiteConfiguration(
            siteName: 'Hand wired',
            siteUrl: 'https://hand-wired.example',
            languages: [['locale' => 'en_US', 'code' => 'en', 'title' => 'English']],
        ));
        $services->set(SignInController::class)->tag('controller.service_arguments');
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('app_login', '/login')->controller(SignInController::class);
        $routes->add('app_logout', '/logout')->methods(['GET']);
        SymfonyRoutes::configure($routes);
        $routes->import('@OpenStudioUxShowcaseBundle/config/routes.php')->prefix('/_showcase');
    }
}

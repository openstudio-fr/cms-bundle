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

use OpenStudio\CmsBundle\OpenStudioCmsBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * A host that registers `OpenStudioCmsBundle` the way Symfony Flex does on install, and writes nothing under `openstudio_cms:`
 * (`$configuration` given: that key as written). It records, when the merged container is about to be optimised, which of the
 * definitions it is asked about the container holds: a service nobody uses is removed from the compiled container, so a booted
 * container cannot tell a service that was never registered from one that was dropped.
 */
final class InertBundleKernel extends BaseKernel
{
    use MicroKernelTrait;

    /** @var array<string, bool> */
    public array $defined = [];

    private readonly string $stamp;

    /**
     * @param list<class-string>        $asked
     * @param array<string, mixed>|null $configuration
     */
    public function __construct(private readonly array $asked, private readonly ?array $configuration = null, private readonly string $name = 'inert')
    {
        $this->stamp = bin2hex(random_bytes(6));
        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new OpenStudioCmsBundle();
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__, 2);
    }

    public function getCacheDir(): string
    {
        // A new folder for each kernel: a container found in the cache is not built, so the recording would not run. The
        // name holds a dot, which the suites of the demonstration leave alone when they rename the live caches.
        return sys_get_temp_dir().'/openstudio-cms-demo/cache/inert.'.$this->name.'.'.$this->stamp;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/openstudio-cms-demo/log';
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new class($this) implements CompilerPassInterface {
            public function __construct(private readonly InertBundleKernel $kernel)
            {
            }

            public function process(ContainerBuilder $container): void
            {
                foreach ($this->kernel->asked() as $id) {
                    $this->kernel->defined[$id] = $container->hasDefinition($id);
                }
            }
        });
    }

    /**
     * @return list<class-string>
     */
    public function asked(): array
    {
        return $this->asked;
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['secret' => 'inert', 'http_method_override' => false, 'test' => true]);

        if (null !== $this->configuration) {
            $container->extension('openstudio_cms', $this->configuration);
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
    }
}

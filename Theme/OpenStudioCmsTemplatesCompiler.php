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

namespace TheliaCMS\Theme;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Names the `templates/` folder of the module `@OpenStudioCms` as well, the namespace the templates of the core are
 * named by on every host (Thelia keeps `@TheliaCMSModule` for the templates of the module itself).
 */
final class OpenStudioCmsTemplatesCompiler implements CompilerPassInterface
{
    public const string NAMESPACE = 'OpenStudioCms';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('twig.loader.native_filesystem')) {
            return;
        }

        $container->getDefinition('twig.loader.native_filesystem')
            ->addMethodCall('addPath', [\dirname(__DIR__).'/templates', self::NAMESPACE]);
    }
}

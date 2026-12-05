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

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

/*
 * Run in a process of its own by `WithoutShowcaseTest`: loads the services of the core the way a host does, with the
 * classes of the component showcase hidden from the autoloader when asked (`hide`), and prints what it found as JSON.
 *
 * Reading a class of the library without the showcase is a fatal error (an interface that does not exist), which is
 * what this has to survive: every class the load registered is read.
 *
 * Arguments: the autoloader of Composer the tests run on, the root of the module, then `hide` or `show`.
 */
[, $autoload, $root, $mode] = $argv + [null, null, null, 'show'];

$loader = require $autoload;
// What the host maps to the module, here as well: the code under test is the one of this root.
$loader->addPsr4('OpenStudio\\CmsBundle\\', $root.'/src/', true);
$loader->addPsr4('OpenStudio\\CmsBundle\\Tests\\', $root.'/Tests/', true);

if ('hide' === $mode) {
    spl_autoload_unregister([$loader, 'loadClass']);
    spl_autoload_register(static function (string $class) use ($loader): void {
        if (!str_starts_with($class, 'OpenStudio\\UxShowcaseBundle\\')) {
            $loader->loadClass($class);
        }
    }, true, true);
}

$builder = new ContainerBuilder();
(new PhpFileLoader($builder, new FileLocator(__DIR__)))->load(__DIR__.'/core-services-config.php');

// The load leaves an abstract definition named after each namespace it walked: not a service.
$services = array_filter($builder->getDefinitions(), static fn ($definition): bool => !$definition->isAbstract());
$unreadable = [];

foreach ($services as $id => $definition) {
    $class = $definition->getClass() ?? $id;

    if (class_exists($class) || interface_exists($class)) {
        continue;
    }

    $unreadable[] = $class;
}

echo json_encode([
    'showcaseInstalled' => interface_exists('OpenStudio\\UxShowcaseBundle\\Library\\ComponentLibraryInterface'),
    'definitions' => count($services),
    'showcaseDefinitions' => array_values(array_filter(array_keys($services), static fn (string $id): bool => str_starts_with($id, 'OpenStudio\\CmsBundle\\Showcase\\'))),
    'providerAutoconfigured' => $builder->hasDefinition('OpenStudio\\CmsBundle\\Showcase\\CmsExampleProvider') ? $builder->getDefinition('OpenStudio\\CmsBundle\\Showcase\\CmsExampleProvider')->isAutoconfigured() : null,
    'unreadable' => $unreadable,
], \JSON_THROW_ON_ERROR);

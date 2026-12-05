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

namespace OpenStudio\CmsBundle\Symfony\Theme;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Twig\Loader\FilesystemLoader;

/**
 * The Twig loader of the bundle: the folders of the front theme (the theme first, then the themes it inherits from),
 * their `components/` under the namespace of the components, and the `templates/` of the bundle under `OpenStudioCms`,
 * the namespace the templates of the core are named by on every host, and the minimal layout of the screens of the
 * back office under `CmsAdmin`.
 *
 * Defined by `SymfonyServices` and tagged `twig.loader` with a priority below the native loader of the application: a
 * template of the application hides the same template of the theme. The parameters are read when the service is built,
 * so an application may set them before or after it calls `SymfonyServices::configure()`.
 */
final class ThemeLoader extends FilesystemLoader
{
    /** The namespace of the templates of the module. */
    public const string MODULE_NAMESPACE = 'OpenStudioCms';

    /** The namespace of the layout of the screens: a host that draws its own back office maps it to its folder and wins. */
    public const string ADMIN_NAMESPACE = 'CmsAdmin';

    /** The priority of the loader: the native loader of Twig has 0. */
    public const int PRIORITY = -10;

    public function __construct(ParameterBagInterface $parameters)
    {
        parent::__construct();

        $componentNamespace = TwigFrontTheme::componentNamespaceOf($parameters);

        foreach (TwigFrontTheme::directoriesOf($parameters) as $directory) {
            $this->addPath($directory);

            if (is_dir($directory.'/'.TwigFrontTheme::COMPONENTS_DIRECTORY)) {
                $this->addPath($directory.'/'.TwigFrontTheme::COMPONENTS_DIRECTORY, $componentNamespace);
            }
        }

        $this->addPath(TwigFrontTheme::moduleTemplates(), self::MODULE_NAMESPACE);
        // The minimal layout of the screens: below the native loader, so a path of the application for `CmsAdmin` hides it.
        $this->addPath(TwigFrontTheme::moduleTemplates().'/admin/default', self::ADMIN_NAMESPACE);
    }
}

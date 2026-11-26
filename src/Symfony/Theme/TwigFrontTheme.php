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

use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use OpenStudio\CmsBundle\Theme\FrontTheme;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The front theme of a Symfony application, drawn by Twig.
 *
 * The folders come from the parameter `openstudio_cms.theme_directories`, the
 * theme first and then the themes it inherits from; without it, the default
 * theme of the bundle. They are added to the Twig loader once, after the
 * `templates/` of the application, so a template of the application hides the
 * same template of the theme; the components of each folder (`components/`)
 * are read under the namespace of `openstudio_cms.theme_namespace`. The
 * parameter `openstudio_cms.theme_heading_looks` says whether the theme ships
 * a look for each heading level.
 */
final readonly class TwigFrontTheme implements FrontTheme
{
    /** The namespace of the components of the default theme. */
    public const string DEFAULT_NAMESPACE = 'OpenStudioTheme';

    private const string COMPONENTS_DIRECTORY = 'components';

    /** @var list<string> */
    private array $directories;

    private string $componentNamespace;

    private bool $headingLooks;

    public function __construct(
        private Environment $twig,
        #[Autowire(service: 'twig.loader.native_filesystem')]
        FilesystemLoader $loader,
        ParameterBagInterface $parameters,
    ) {
        $directories = $parameters->has(SymfonyServices::THEME_DIRECTORIES)
            ? $parameters->get(SymfonyServices::THEME_DIRECTORIES)
            : [self::defaultDirectory()];

        $this->directories = array_values(array_map(
            static fn (mixed $directory): string => rtrim((string) $directory, '/\\'),
            \is_array($directories) ? $directories : [$directories],
        ));
        $this->componentNamespace = $parameters->has(SymfonyServices::THEME_NAMESPACE)
            ? (string) $parameters->get(SymfonyServices::THEME_NAMESPACE)
            : self::DEFAULT_NAMESPACE;
        $this->headingLooks = $parameters->has(SymfonyServices::THEME_HEADING_LOOKS) && (bool) $parameters->get(SymfonyServices::THEME_HEADING_LOOKS);

        foreach ($this->directories as $directory) {
            $loader->addPath($directory);

            if (is_dir($directory.'/'.self::COMPONENTS_DIRECTORY)) {
                $loader->addPath($directory.'/'.self::COMPONENTS_DIRECTORY, $this->componentNamespace);
            }
        }
    }

    /** The folder of the default theme of the bundle, `templates/default-theme` at its root. */
    public static function defaultDirectory(): string
    {
        return \dirname(__DIR__, 3).'/templates/default-theme';
    }

    public function directories(): array
    {
        return $this->directories;
    }

    public function templateFile(string $name): ?string
    {
        $file = $name.'.html.twig';

        return $this->twig->getLoader()->exists($file) ? $file : null;
    }

    public function render(string $template, array $context = []): string
    {
        return $this->twig->render($template, $context);
    }

    public function componentNamespace(): string
    {
        return $this->componentNamespace;
    }

    public function shipsHeadingLooks(): bool
    {
        return $this->headingLooks;
    }
}

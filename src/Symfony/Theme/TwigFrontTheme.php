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

use OpenStudio\CmsBundle\Symfony\Settings\ListParameter;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use OpenStudio\CmsBundle\Theme\FrontTheme;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Twig\Environment;

/**
 * The front theme of a Symfony application, drawn by Twig.
 *
 * The folders come from the parameter `openstudio_cms.theme_directories`, the
 * theme first and then the themes it inherits from; without it, the default
 * theme of the bundle. `ThemeLoader` puts them in the Twig loader, after the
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

    public const string COMPONENTS_DIRECTORY = 'components';

    /** @var list<string> */
    private array $directories;

    private string $componentNamespace;

    private bool $headingLooks;

    public function __construct(
        private Environment $twig,
        ParameterBagInterface $parameters,
    ) {
        $this->directories = self::directoriesOf($parameters);
        $this->componentNamespace = self::componentNamespaceOf($parameters);
        $this->headingLooks = $parameters->has(SymfonyServices::THEME_HEADING_LOOKS) && (bool) $parameters->get(SymfonyServices::THEME_HEADING_LOOKS);
    }

    /**
     * The folders of the theme as the parameters give them, the default theme of the bundle when unset.
     *
     * @return list<string>
     */
    public static function directoriesOf(ParameterBagInterface $parameters): array
    {
        $directories = $parameters->has(SymfonyServices::THEME_DIRECTORIES)
            ? ListParameter::read($parameters, SymfonyServices::THEME_DIRECTORIES)
            : [self::defaultDirectory()];

        if (\is_string($directories) && '' !== $directories) {
            $directories = [$directories];
        }

        if (!\is_array($directories) || !array_is_list($directories)) {
            throw new \InvalidArgumentException(\sprintf('The parameter "%s" must be a list of folders, or one folder.', SymfonyServices::THEME_DIRECTORIES));
        }

        foreach ($directories as $directory) {
            if (!\is_string($directory) || '' === $directory) {
                throw new \InvalidArgumentException(\sprintf('The parameter "%s" must hold only non-empty folder names.', SymfonyServices::THEME_DIRECTORIES));
            }
        }

        return array_map(static fn (string $directory): string => rtrim($directory, '/\\'), $directories);
    }

    public static function componentNamespaceOf(ParameterBagInterface $parameters): string
    {
        return $parameters->has(SymfonyServices::THEME_NAMESPACE)
            ? (string) $parameters->get(SymfonyServices::THEME_NAMESPACE)
            : self::DEFAULT_NAMESPACE;
    }

    /** The `templates/` folder of the bundle, read under the namespace `OpenStudioCms`. */
    public static function moduleTemplates(): string
    {
        return \dirname(__DIR__, 3).'/templates';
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

    /**
     * No route of the bundle serves a view of the theme by its name on a
     * Symfony host: an address that matches a route of the application is
     * answered by that route, which the checker reads first.
     */
    public function servesView(string $view): bool
    {
        return false;
    }
}

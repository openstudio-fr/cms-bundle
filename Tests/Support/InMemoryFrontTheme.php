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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Theme\FrontTheme;

/**
 * The front theme of a host held in memory, for the unit tests of the code
 * that reads its folders or draws its templates. A template is a text where
 * `{{ name }}` is replaced by the context value of that name.
 */
final readonly class InMemoryFrontTheme implements FrontTheme
{
    /**
     * @param list<string>                         $directories the theme first, then its parents
     * @param array<string, array<string, string>> $files       the templates of each folder, by folder then by file name with its extension
     * @param array<string, string>                $namespaced  the templates a host names by a namespaced path
     * @param list<string>                         $servedViews the views the host serves at an address of their name
     */
    public function __construct(
        private array $directories = [],
        private array $files = [],
        private array $namespaced = [],
        private string $componentNamespace = 'Flexy',
        private bool $headingLooks = false,
        private array $servedViews = [],
    ) {
    }

    public function directories(): array
    {
        return $this->directories;
    }

    public function templateFile(string $name): ?string
    {
        $file = $name.'.html.twig';

        foreach ($this->directories as $directory) {
            if (isset($this->files[$directory][$file])) {
                return $file;
            }
        }

        return null;
    }

    public function render(string $template, array $context = []): string
    {
        $source = $this->namespaced[$template] ?? null;

        foreach ($this->directories as $directory) {
            $source ??= $this->files[$directory][$template] ?? null;
        }

        if (null === $source) {
            throw new \RuntimeException(\sprintf('Template file %s cannot be found.', $template));
        }

        $replacements = [];

        foreach ($context as $name => $value) {
            $replacements['{{ '.$name.' }}'] = \is_scalar($value) ? (string) $value : '';
        }

        return strtr($source, $replacements);
    }

    public function componentNamespace(): string
    {
        return $this->componentNamespace;
    }

    public function shipsHeadingLooks(): bool
    {
        return $this->headingLooks;
    }

    public function servesView(string $view): bool
    {
        return \in_array($view, $this->servedViews, true);
    }
}

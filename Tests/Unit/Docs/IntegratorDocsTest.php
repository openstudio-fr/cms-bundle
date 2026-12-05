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

namespace OpenStudio\CmsBundle\Tests\Unit\Docs;

use PHPUnit\Framework\TestCase;

/**
 * The integrator documentation (`docs/site/docs/`) names what a Symfony host configures and calls: every parameter of
 * `SymfonyServices`, every value of `SiteConfiguration`, every route `SymfonyRoutes` adds. Read from the source files
 * rather than through the classes, so that a new parameter or route fails here until its page names it.
 */
final class IntegratorDocsTest extends TestCase
{
    private const string CONFIGURATION_PAGE = 'configuration.md';

    /** Where a route is documented, by the start of its name; the other routes are on the front output page. */
    private const array ROUTE_PAGES = [
        'admin.' => 'back-office.md',
        'cms.admin_' => 'back-office.md',
        'cms.api.' => 'read-api.md',
        'openstudio_cms_media_' => 'media-library.md',
    ];

    private const string DEFAULT_ROUTE_PAGE = 'front-output.md';

    public function testEveryParameterOfTheSymfonyAdapterIsInTheConfigurationReference(): void
    {
        $parameters = $this->parameters();

        self::assertContains('openstudio_cms.media_directory', $parameters, 'The reading of the parameters finds the required one.');
        self::assertSame([], $this->missingFrom(self::CONFIGURATION_PAGE, $parameters), 'Parameters missing from docs/site/docs/'.self::CONFIGURATION_PAGE.'.');
    }

    public function testEveryValueOfTheSiteConfigurationIsInTheConfigurationReference(): void
    {
        preg_match_all('/public (?:string|bool|int|array) \$(\w+) =/', $this->source('src/Symfony/Settings/SiteConfiguration.php'), $matches);
        $values = $matches[1];

        self::assertContains('siteName', $values, 'The reading of the constructor finds the name of the site.');
        self::assertSame([], $this->missingFrom(self::CONFIGURATION_PAGE, $values), 'Values of SiteConfiguration missing from docs/site/docs/'.self::CONFIGURATION_PAGE.'.');
    }

    public function testEveryKeyOfTheAiConfigurationAndItsArgumentAreInTheConfigurationReference(): void
    {
        preg_match('/public const array KEYS = \\[([^\\]]+)\\]/', $this->source('src/Symfony/Ai/AiConfiguration.php'), $declared);
        preg_match_all("/'([a-z_]+)'/", $declared[1] ?? '', $matches);
        $keys = $matches[1];

        self::assertContains('prompt_retention_days', $keys, 'The reading of the keys finds the last one.');
        self::assertSame([], $this->missingFrom(self::CONFIGURATION_PAGE, [...$keys, '$ai', 'openstudio_cms.ai']), 'Keys of openstudio_cms.ai missing from docs/site/docs/'.self::CONFIGURATION_PAGE.'.');

        foreach ($keys as $key) {
            self::assertStringContainsString('`'.$key.'`', $this->source('docs/site/docs/ai.md'), $key.' is explained on the AI page.');
        }
    }

    public function testEveryKeyOfTheTreeOfTheBundleIsInTheConfigurationReference(): void
    {
        $source = $this->source('src/OpenStudioCmsBundle.php');
        preg_match_all("/->(?:scalarNode|booleanNode|integerNode|enumNode|variableNode|arrayNode)\\('([a-z_]+)'\\)/", $source, $declared);
        $keys = array_values(array_unique($declared[1]));

        foreach (['sign_in_route', 'media_directory', 'page_controller', 'site', 'languages', 'ai', 'theme', 'directories', 'heading_looks', 'sender_rate_limit_active', 'platform', 'reference_file_judge'] as $known) {
            self::assertContains($known, $keys, 'The reading of the tree finds '.$known.'.');
        }

        // A key is written on its own or in its dotted path (`site.name`, `theme.directories`): the last segment is what is looked for.
        $text = $this->source('docs/site/docs/'.self::CONFIGURATION_PAGE);
        $missing = array_values(array_filter($keys, static fn (string $key): bool => 1 !== preg_match('/`(?:[a-z_]+\.)*'.preg_quote($key, '/').'`/', $text)));

        self::assertSame([], $missing, 'Keys of openstudio_cms: missing from docs/site/docs/'.self::CONFIGURATION_PAGE.'.');
    }

    public function testEveryRouteOfTheSymfonyAdapterIsOnItsPage(): void
    {
        $routes = $this->routes();

        foreach (['cms.api.page', 'admin.cms.tags.list', 'openstudio_cms_media_image', 'cms.admin_asset', 'cms.block_styles', 'admin.cms.text.generate', 'admin.cms.pages.content.component.generate'] as $known) {
            self::assertContains($known, $routes, 'The reading of the routes finds '.$known.'.');
        }

        $missing = [];

        foreach ($routes as $route) {
            $page = $this->pageOf($route);

            if ([] !== $this->missingFrom($page, [$route])) {
                $missing[] = $route.' ('.$page.')';
            }
        }

        self::assertSame([], $missing, 'Routes missing from their page of docs/site/docs/.');
    }

    /**
     * The parameters `SymfonyServices` declares as constants, and those an adapter autowires by name.
     *
     * @return list<string>
     */
    private function parameters(): array
    {
        preg_match_all("/public const string \\w+ = '(openstudio_cms\\.[a-z_]+)'/", $this->source('src/Symfony/SymfonyServices.php'), $declared);
        $parameters = $declared[1];

        foreach ($this->phpFilesUnder('src') as $file) {
            preg_match_all('/%(openstudio_cms\.[a-z_]+)%/', (string) file_get_contents($file), $autowired);
            $parameters = [...$parameters, ...$autowired[1]];
        }

        return array_values(array_unique($parameters));
    }

    /**
     * The names of the routes `SymfonyRoutes::configure()` adds by hand, and those of the controllers it imports.
     *
     * @return list<string>
     */
    private function routes(): array
    {
        $source = $this->source('src/Symfony/SymfonyRoutes.php');
        $imports = $this->importsOf($source);

        preg_match_all("/->add\\('([^']+)'/", $source, $added);
        $routes = $added[1];

        // A name given by a constant of another class: `->add(SymfonyAdminAssets::ROUTE, …)`.
        preg_match_all('/->add\((\w+)::(\w+)/', $source, $constants, \PREG_SET_ORDER);

        foreach ($constants as [, $class, $constant]) {
            preg_match("/const string {$constant} = '([^']+)'/", $this->source($this->fileOf($imports[$class])), $value);
            $routes[] = $value[1];
        }

        preg_match_all('/\b(\w+Controller)::class/', $source, $controllers);

        foreach (array_unique($controllers[1]) as $controller) {
            $routes = [...$routes, ...$this->attributeRoutesOf($this->source($this->fileOf($imports[$controller])))];
        }

        // The screens that call the generator, imported through a loader of their own where the host has the AI.
        if (str_contains($source, 'GenerationRoutes::TYPE')) {
            $loader = $this->source('src/Symfony/Routing/GenerationRoutes.php');
            $loaderImports = $this->importsOf($loader);
            preg_match_all('/\b(\w+Controller)::class/', $loader, $generation);

            foreach (array_unique($generation[1]) as $controller) {
                $routes = [...$routes, ...$this->attributeRoutesOf($this->source($this->fileOf($loaderImports[$controller])))];
            }
        }

        return array_values(array_unique($routes));
    }

    /**
     * The names of the `#[Route]` attributes of a controller: the name of the class route, if any, before each method's.
     *
     * @return list<string>
     */
    private function attributeRoutesOf(string $source): array
    {
        $class = strpos($source, "\nfinal ") ?: (strpos($source, "\nclass ") ?: 0);
        preg_match_all('/#\[Route\((.*?)\)\]\s*\n/s', $source, $attributes, \PREG_OFFSET_CAPTURE);

        $prefix = '';
        $names = [];

        foreach ($attributes[1] as [$arguments, $offset]) {
            $name = preg_match("/name:\\s*'([^']*)'/", $arguments, $found) ? $found[1] : null;

            if ($offset < $class) {
                $prefix = $name ?? '';
            } elseif (null !== $name) {
                $names[] = $prefix.$name;
            }
        }

        return $names;
    }

    /**
     * @return array<string, string> the short name of each imported class, to its full name
     */
    private function importsOf(string $source): array
    {
        preg_match_all('/^use ([\w\\\\]+\\\\(\w+));$/m', $source, $uses, \PREG_SET_ORDER);

        $imports = [];

        foreach ($uses as [, $full, $short]) {
            $imports[$short] = $full;
        }

        return $imports;
    }

    private function fileOf(string $class): string
    {
        self::assertStringStartsWith('OpenStudio\\CmsBundle\\', $class, 'A route of the bundle comes from a class of the bundle.');

        return 'src/'.str_replace('\\', '/', substr($class, \strlen('OpenStudio\\CmsBundle\\'))).'.php';
    }

    private function pageOf(string $route): string
    {
        foreach (self::ROUTE_PAGES as $start => $page) {
            if (str_starts_with($route, $start)) {
                return $page;
            }
        }

        return self::DEFAULT_ROUTE_PAGE;
    }

    /**
     * @param list<string> $names
     *
     * @return list<string> the names the page does not write as code (between backquotes)
     */
    private function missingFrom(string $page, array $names): array
    {
        $text = $this->source('docs/site/docs/'.$page);

        return array_values(array_filter($names, static fn (string $name): bool => !str_contains($text, '`'.$name.'`')));
    }

    private function source(string $path): string
    {
        $file = \dirname(__DIR__, 3).'/'.$path;
        self::assertFileExists($file);

        return (string) file_get_contents($file);
    }

    /**
     * @return list<string>
     */
    private function phpFilesUnder(string $directory): array
    {
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 3).'/'.$directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && 'php' === $file->getExtension()) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}

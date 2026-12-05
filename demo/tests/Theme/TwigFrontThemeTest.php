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

namespace App\Tests\Theme;

use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use OpenStudio\CmsBundle\Symfony\Theme\ThemeLoader;
use OpenStudio\CmsBundle\Symfony\Theme\TwigFrontTheme;
use OpenStudio\CmsBundle\Theme\FrontTheme;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Filesystem;
use OpenStudio\CmsBundle\Tests\Contract\Theme\FrontThemeContract;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * The front theme of a Symfony application: the folders its configuration
 * lists, read through the Twig loader. The contract runs on folders written to
 * the temporary directory, each a plain folder of Twig files.
 */
final class TwigFrontThemeTest extends TestCase
{
    use FrontThemeContract;

    private const string NAMESPACE = 'Fixture';

    private string $root = '';

    /** @var array<string, string> */
    private array $paths = [];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/openstudio-cms-theme-'.bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->root);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    protected function themeShipping(array $folders, bool $headingLooks = false): FrontTheme
    {
        $this->paths = [];
        $directories = [];

        foreach ($folders as $folder) {
            $directory = $this->root.'/themes/'.$folder['name'];
            $this->paths[$folder['name']] = $directory;
            $directories[] = $directory;

            foreach ($folder['files'] as $file => $content) {
                (new Filesystem())->dumpFile($directory.'/'.$file, $content);
            }
        }

        (new Filesystem())->dumpFile($this->root.'/host/probe.html.twig', 'host {{ first }} and {{ second }}');

        return $this->theme([
            // A host may write a folder with its trailing separator: the theme answers without it.
            SymfonyServices::THEME_DIRECTORIES => array_map(static fn (string $directory): string => $directory.'/', $directories),
            SymfonyServices::THEME_NAMESPACE => self::NAMESPACE,
            SymfonyServices::THEME_HEADING_LOOKS => $headingLooks,
        ]);
    }

    protected function hostServesViewsByName(): bool
    {
        return false;
    }

    protected function pathOf(string $folder): string
    {
        return $this->paths[$folder];
    }

    protected function namespacedTemplate(): array
    {
        return ['template' => '@Host/probe.html.twig', 'context' => ['first' => 'Ada', 'second' => 'Grace'], 'contains' => ['host Ada and Grace']];
    }

    protected function expectedComponentNamespace(): string
    {
        return self::NAMESPACE;
    }

    public function testWithNothingConfiguredTheThemeIsTheDefaultOneOfTheBundle(): void
    {
        $theme = $this->theme([]);

        self::assertSame([TwigFrontTheme::defaultDirectory()], $theme->directories());
        self::assertSame(TwigFrontTheme::DEFAULT_NAMESPACE, $theme->componentNamespace());
        self::assertFalse($theme->shipsHeadingLooks());
        self::assertSame('base.html.twig', $theme->templateFile('base'), 'The placeholder layout of the default theme.');
        self::assertDirectoryExists(TwigFrontTheme::defaultDirectory());
    }

    public function testNoViewOfTheThemeIsServedAtAnAddressOfItsName(): void
    {
        $theme = $this->theme([]);

        self::assertSame('base.html.twig', $theme->templateFile('base'));
        self::assertFalse($theme->servesView('base'), 'The application has no route that serves a view by its name, even one the theme ships.');
        self::assertFalse($theme->servesView('contact'));
    }

    public function testAHostThatListsNoFolderHasNoTheme(): void
    {
        $theme = $this->theme([SymfonyServices::THEME_DIRECTORIES => []]);

        self::assertSame([], $theme->directories());
        self::assertNull($theme->templateFile('base'));
    }

    public function testASingleFolderGivenAsAStringIsOneFolder(): void
    {
        (new Filesystem())->dumpFile($this->root.'/single/'.$this->fixture('band').'.html.twig', 'single band {{ who }}');
        $theme = $this->theme([SymfonyServices::THEME_DIRECTORIES => $this->root.'/single/']);

        self::assertSame([$this->root.'/single'], $theme->directories());
        self::assertSame('single band Ada', $theme->render((string) $theme->templateFile($this->fixture('band')), ['who' => 'Ada']));
    }

    public function testAFolderThatDoesNotExistIsRefusedWithItsName(): void
    {
        $this->expectException(LoaderError::class);
        $this->expectExceptionMessage('/nowhere');

        $this->theme([SymfonyServices::THEME_DIRECTORIES => [$this->root.'/nowhere']]);
    }

    public function testATemplateOfTheApplicationHidesTheSameTemplateOfTheTheme(): void
    {
        (new Filesystem())->dumpFile($this->root.'/app/'.$this->fixture('band').'.html.twig', 'application band {{ who }}');
        $loader = new FilesystemLoader([$this->root.'/app']);
        $theme = $this->theme([SymfonyServices::THEME_DIRECTORIES => $this->writeFolders()], $loader);

        self::assertSame('application band Ada', $theme->render((string) $theme->templateFile($this->fixture('band')), ['who' => 'Ada']));
    }

    public function testTheComponentsOfEachFolderAreReadUnderTheNamespaceNearestFirst(): void
    {
        $directories = $this->writeFolders();
        (new Filesystem())->dumpFile($directories[0].'/components/Atoms/Pill/Base.html.twig', 'child pill');
        (new Filesystem())->dumpFile($directories[1].'/components/Atoms/Pill/Base.html.twig', 'parent pill');
        (new Filesystem())->dumpFile($directories[1].'/components/Atoms/Tag/Base.html.twig', 'parent tag');
        $loader = new FilesystemLoader();
        $theme = $this->theme([SymfonyServices::THEME_DIRECTORIES => $directories, SymfonyServices::THEME_NAMESPACE => 'Parts'], $loader);

        self::assertSame('Parts', $theme->componentNamespace());
        self::assertSame('child pill', $theme->render('@Parts/Atoms/Pill/Base.html.twig'));
        self::assertSame('parent tag', $theme->render('@Parts/Atoms/Tag/Base.html.twig'));
    }

    /**
     * @return list<string>
     */
    private function writeFolders(): array
    {
        $directories = [];

        foreach (['child', 'parent'] as $name) {
            $directories[] = $this->root.'/themes/'.$name;
            (new Filesystem())->dumpFile($this->root.'/themes/'.$name.'/'.$this->fixture('band').'.html.twig', $name.' band {{ who }}');
        }

        return $directories;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function theme(array $parameters, ?FilesystemLoader $loader = null): TwigFrontTheme
    {
        $loader ??= new FilesystemLoader();
        (new Filesystem())->mkdir($this->root.'/host');
        $loader->addPath($this->root.'/host', 'Host');

        // As the container assembles it: the loader of the application first, then the one of the bundle.
        $bag = new ParameterBag($parameters);

        return new TwigFrontTheme(new Environment(new ChainLoader([$loader, new ThemeLoader($bag)])), $bag);
    }
}

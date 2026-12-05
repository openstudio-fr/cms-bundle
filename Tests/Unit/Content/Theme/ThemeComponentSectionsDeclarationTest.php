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

namespace OpenStudio\CmsBundle\Tests\Unit\Content\Theme;

use OpenStudio\CmsBundle\Content\Theme\ComponentPropsReader;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSections;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\UX\TwigComponent\ComponentRendererInterface;
use OpenStudio\CmsBundle\Tests\Support\InMemoryFrontTheme;
use Twig\Environment;

/**
 * What the theme declares is read from the folders the host gives, the
 * nearest declaration winning whole.
 */
final class ThemeComponentSectionsDeclarationTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/theliacms-declaration-'.bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->root.'/child/config/theliacms.yaml', "sections:\n    components:\n        - Molecules:Child:Base\n    hidden:\n        - Partial:cms-form\n");
        $filesystem->dumpFile($this->root.'/parent/config/theliacms.yaml', "sections:\n    components:\n        - Molecules:Parent:Base\n");
        $filesystem->dumpFile($this->root.'/bare/index.html.twig', '');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testTheNearestDeclarationOfTheFoldersWinsWhole(): void
    {
        $sections = $this->sections([$this->root.'/child', $this->root.'/parent']);

        self::assertSame(['Molecules:Child:Base'], $sections->declaration()->components);
        self::assertSame(['Partial:cms-form'], $sections->hidden());
    }

    public function testAThemeWithoutADeclarationInheritsTheOneOfItsParent(): void
    {
        $sections = $this->sections([$this->root.'/bare', $this->root.'/parent']);

        self::assertSame(['Molecules:Parent:Base'], $sections->declaration()->components);
    }

    public function testWhenTheThemeShipsALookForEachHeadingTheSixHeadingsAreOffered(): void
    {
        self::assertSame([], $this->sections([$this->root.'/child'])->declaration()->headingStyles);
        self::assertSame(['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], array_keys($this->sections([$this->root.'/child'], true)->declaration()->headingStyles));
    }

    public function testWithoutAComponentRendererTheThemeOpensNoComponentAndPutsNoSectionAway(): void
    {
        $with = $this->sections([$this->root.'/child']);
        $without = $this->sections([$this->root.'/child'], renderer: false);

        self::assertSame(['Partial:cms-form'], $with->hidden());
        self::assertSame([], $without->hidden());
        self::assertSame(['Molecules:Child:Base'], $without->declaration()->components, 'What the theme declares is still read.');
    }

    /**
     * @param list<string> $directories
     */
    private function sections(array $directories, bool $headingLooks = false, bool $renderer = true): ThemeComponentSections
    {
        $theme = new InMemoryFrontTheme($directories, headingLooks: $headingLooks);

        return new ThemeComponentSections(
            $theme,
            new ComponentPropsReader($this->createStub(Environment::class), $this->createStub(UrlGeneratorInterface::class), $theme),
            new NullLogger(),
            $renderer ? $this->createStub(ComponentRendererInterface::class) : null,
        );
    }
}

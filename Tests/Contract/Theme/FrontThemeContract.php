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

namespace OpenStudio\CmsBundle\Tests\Contract\Theme;

use OpenStudio\CmsBundle\Theme\FrontTheme;

/**
 * The contract of the front theme port, written once and run with each
 * adapter: a test case of the adapter builds a theme out of folders given
 * nearest first (a theme and the themes it inherits from), each holding the
 * templates given, as its host does.
 *
 * A template is a text where `{{ name }}` stands for the context value of
 * that name. Names of templates carry a tag of the test, so that a host that
 * keeps what it found in a cache from a test to the next cannot answer for
 * another test.
 */
trait FrontThemeContract
{
    private ?string $fixtureTag = null;

    /**
     * The theme the host draws with when these folders hold these templates
     * (file name with its extension, relative to the folder, and text), the
     * nearest folder first. With `$headingLooks`, a theme that ships a look
     * for each heading level; without, one that does not.
     *
     * @param list<array{name: string, files: array<string, string>}> $folders
     */
    abstract protected function themeShipping(array $folders, bool $headingLooks = false): FrontTheme;

    /** The absolute path the folder of this name has in the theme last built by themeShipping(). */
    abstract protected function pathOf(string $folder): string;

    /**
     * A template the host names by a namespaced path, with the context to
     * draw it with and the words the drawing holds, one per context value.
     *
     * @return array{template: string, context: array<string, mixed>, contains: list<string>}
     */
    abstract protected function namespacedTemplate(): array;

    /** The namespace under which the host reads the components of its theme. */
    abstract protected function expectedComponentNamespace(): string;

    /**
     * Whether the host serves a view of its theme at an address of the view's own name (`/contact` for `contact`):
     * Thelia does, a Symfony application has no such route.
     */
    abstract protected function hostServesViewsByName(): bool;

    public function testTheFoldersAreTheThemeThenItsParentsNearestFirst(): void
    {
        $theme = $this->themeShipping([
            $this->folder('grandchild'),
            $this->folder('child'),
            $this->folder('parent'),
        ]);

        self::assertSame(
            [$this->pathOf('grandchild'), $this->pathOf('child'), $this->pathOf('parent')],
            $theme->directories(),
        );
    }

    public function testNoFolderEndsWithASeparator(): void
    {
        $theme = $this->themeShipping([$this->folder('child'), $this->folder('parent')]);

        foreach ($theme->directories() as $directory) {
            self::assertStringEndsNotWith('/', $directory);
            self::assertStringEndsNotWith('\\', $directory);
        }
    }

    public function testATemplateOfTheThemeHidesTheSameTemplateOfItsParent(): void
    {
        $theme = $this->themeShipping($this->twoFolders());
        $file = $theme->templateFile($this->fixture('band'));

        self::assertSame($this->fixture('band').'.html.twig', $file);
        self::assertSame('child band Ada', $theme->render((string) $file, ['who' => 'Ada']));
    }

    public function testATemplateOnlyTheParentShipsIsFound(): void
    {
        $theme = $this->themeShipping($this->twoFolders());
        $file = $theme->templateFile($this->fixture('parent-only'));

        self::assertSame($this->fixture('parent-only').'.html.twig', $file);
        self::assertSame('parent only Ada', $theme->render((string) $file, ['who' => 'Ada']));
    }

    public function testATemplateOnlyTheThemeShipsIsFound(): void
    {
        $theme = $this->themeShipping($this->twoFolders());
        $file = $theme->templateFile($this->fixture('child-only'));

        self::assertSame($this->fixture('child-only').'.html.twig', $file);
        self::assertSame('child only Ada', $theme->render((string) $file, ['who' => 'Ada']));
    }

    public function testATemplateNoFolderShipsIsNull(): void
    {
        $theme = $this->themeShipping($this->twoFolders());

        self::assertNull($theme->templateFile($this->fixture('nobody')));
        self::assertNull($theme->templateFile($this->fixture('sub').'/nobody'));
    }

    public function testATemplateInASubfolderIsFoundByItsRelativeName(): void
    {
        $theme = $this->themeShipping($this->twoFolders());
        $file = $theme->templateFile($this->fixture('sub').'/nested');

        self::assertSame($this->fixture('sub').'/nested.html.twig', $file);
        self::assertSame('nested Ada', $theme->render((string) $file, ['who' => 'Ada']));
    }

    public function testEveryValueOfTheContextReachesTheTemplate(): void
    {
        $theme = $this->themeShipping($this->twoFolders());

        self::assertSame('1-2', $theme->render((string) $theme->templateFile($this->fixture('context')), ['first' => '1', 'second' => '2']));
        self::assertSame('2-1', $theme->render((string) $theme->templateFile($this->fixture('context')), ['first' => '2', 'second' => '1']));
    }

    public function testANamespacedPathOfTheHostIsDrawn(): void
    {
        ['template' => $template, 'context' => $context, 'contains' => $contains] = $this->namespacedTemplate();
        $drawn = $this->themeShipping($this->twoFolders())->render($template, $context);

        self::assertNotSame([], $contains);

        foreach ($contains as $words) {
            self::assertStringContainsString($words, $drawn);
        }
    }

    public function testAskingTwiceForTheSameTemplateGivesTheSameFile(): void
    {
        $theme = $this->themeShipping($this->twoFolders());

        $first = $theme->templateFile($this->fixture('band'));
        $second = $theme->templateFile($this->fixture('band'));

        self::assertSame($first, $second, 'Asking twice gives the same answer.');
        self::assertSame('child band Grace', $theme->render((string) $first, ['who' => 'Grace']));
    }

    public function testTheComponentsAreReadUnderTheNamespaceOfTheHostTheme(): void
    {
        $namespace = $this->themeShipping($this->twoFolders())->componentNamespace();

        self::assertSame($this->expectedComponentNamespace(), $namespace);
        self::assertStringStartsNotWith('@', $namespace);
    }

    public function testAThemeThatShipsALookForEachHeadingSaysSo(): void
    {
        self::assertTrue($this->themeShipping([$this->folder('child')], headingLooks: true)->shipsHeadingLooks());
    }

    public function testAThemeThatShipsNoLookForTheHeadingsSaysNo(): void
    {
        self::assertFalse($this->themeShipping($this->twoFolders())->shipsHeadingLooks());
    }

    public function testAViewTheThemeShipsIsServedByItsNameWhereTheHostServesViewsSo(): void
    {
        $theme = $this->themeShipping($this->twoFolders());

        self::assertSame($this->hostServesViewsByName(), $theme->servesView($this->fixture('child-only')));
    }

    public function testAViewNoFolderShipsIsNeverServed(): void
    {
        $theme = $this->themeShipping($this->twoFolders());

        self::assertFalse($theme->servesView($this->fixture('nowhere')));
    }

    /** The name a template of this test is given, as the tests of the themes ship it. */
    protected function fixture(string $name): string
    {
        $this->fixtureTag ??= bin2hex(random_bytes(3));

        return 'fx'.$this->fixtureTag.'-'.$name;
    }

    /**
     * @return array{name: string, files: array<string, string>}
     */
    protected function folder(string $name): array
    {
        return ['name' => $name, 'files' => ['index.html.twig' => 'index of '.$name]];
    }

    /**
     * Two folders and the templates that tell a wrong order from the right
     * one: `band` is in both, with a text of its own; the others in one.
     *
     * @return list<array{name: string, files: array<string, string>}>
     */
    private function twoFolders(): array
    {
        $child = $this->folder('child');
        $child['files'] += [
            $this->fixture('band').'.html.twig' => 'child band {{ who }}',
            $this->fixture('child-only').'.html.twig' => 'child only {{ who }}',
            $this->fixture('context').'.html.twig' => '{{ first }}-{{ second }}',
        ];
        $parent = $this->folder('parent');
        $parent['files'] += [
            $this->fixture('band').'.html.twig' => 'parent band {{ who }}',
            $this->fixture('parent-only').'.html.twig' => 'parent only {{ who }}',
            $this->fixture('sub').'/nested.html.twig' => 'nested {{ who }}',
        ];

        return [$child, $parent];
    }
}

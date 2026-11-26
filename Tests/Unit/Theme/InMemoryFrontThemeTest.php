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

namespace TheliaCMS\Tests\Unit\Theme;

use OpenStudio\CmsBundle\Theme\FrontTheme;
use PHPUnit\Framework\TestCase;
use TheliaCMS\Tests\Contract\Theme\FrontThemeContract;
use TheliaCMS\Tests\Support\InMemoryFrontTheme;

/**
 * The double the unit tests read the theme from keeps the contract of the
 * adapters.
 */
final class InMemoryFrontThemeTest extends TestCase
{
    use FrontThemeContract;

    protected function themeShipping(array $folders, bool $headingLooks = false): FrontTheme
    {
        $directories = [];
        $files = [];

        foreach ($folders as $folder) {
            $directories[] = $this->pathOf($folder['name']);
            $files[$this->pathOf($folder['name'])] = $folder['files'];
        }

        return new InMemoryFrontTheme(
            $directories,
            $files,
            ['@Host/probe.html.twig' => 'host {{ first }} and {{ second }}'],
            'Toolkit',
            $headingLooks,
        );
    }

    protected function pathOf(string $folder): string
    {
        return '/themes/'.$folder;
    }

    protected function namespacedTemplate(): array
    {
        return ['template' => '@Host/probe.html.twig', 'context' => ['first' => 'Ada', 'second' => 'Grace'], 'contains' => ['host Ada and Grace']];
    }

    protected function expectedComponentNamespace(): string
    {
        return 'Toolkit';
    }

    public function testAHostWithoutAThemeHasNoFolderAndNoTemplate(): void
    {
        $theme = new InMemoryFrontTheme();

        self::assertSame([], $theme->directories());
        self::assertNull($theme->templateFile('anything'));
    }
}

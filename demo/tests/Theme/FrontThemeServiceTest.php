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

use OpenStudio\CmsBundle\Symfony\Theme\TwigFrontTheme;
use OpenStudio\CmsBundle\Theme\FrontTheme;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The application gets the front theme from the container: its own theme (the
 * probes of the loader) first, then the default theme of the bundle.
 */
final class FrontThemeServiceTest extends KernelTestCase
{
    public function testTheContainerGivesTheThemeOfTheApplicationOnTheDefaultThemeOfTheBundle(): void
    {
        $theme = self::getContainer()->get('test.'.FrontTheme::class);

        self::assertInstanceOf(TwigFrontTheme::class, $theme);
        self::assertSame([\dirname(__DIR__, 2).'/templates/theme-probes', TwigFrontTheme::defaultDirectory()], $theme->directories());
        self::assertNull($theme->templateFile('cmspage'), 'The application has no page layout of its own: the page template of the module is served.');
        self::assertSame('base.html.twig', $theme->templateFile('base'), 'The default theme is on the Twig loader of the application.');
        self::assertStringContainsString('<body class="">', $theme->render('base.html.twig'));
    }
}

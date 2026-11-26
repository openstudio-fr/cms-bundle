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
 * The application gets the front theme from the container, on the default
 * theme of the bundle since it sets no parameter of its own.
 */
final class FrontThemeServiceTest extends KernelTestCase
{
    public function testTheContainerGivesTheDefaultThemeOfTheBundle(): void
    {
        $theme = self::getContainer()->get('test.'.FrontTheme::class);

        self::assertInstanceOf(TwigFrontTheme::class, $theme);
        self::assertSame([TwigFrontTheme::defaultDirectory()], $theme->directories());
        self::assertSame('base.html.twig', $theme->templateFile('base'), 'The default theme is on the Twig loader of the application.');
        self::assertStringContainsString('<body>', $theme->render('base.html.twig'));
    }
}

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

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The Twig loader of the bundle: the templates of the module resolve with no `twig.paths` in the application, and a
 * template of the application hides the same template of the theme.
 */
final class ThemeLoaderTest extends KernelTestCase
{
    public function testTheTemplatesOfTheModuleResolveWithNoPathGivenByTheApplication(): void
    {
        $native = self::getContainer()->get('twig.loader.native_filesystem');
        self::assertInstanceOf(FilesystemLoader::class, $native);
        self::assertSame([], $native->getPaths('TheliaCMSModule'), 'The application registers nothing for the module.');

        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        self::assertTrue($twig->getLoader()->exists('@TheliaCMSModule/front/consent.html.twig'));
        self::assertTrue($twig->getLoader()->exists('@TheliaCMSModule/default-theme/base.html.twig'));
    }

    public function testATemplateOfTheApplicationHidesTheSameTemplateOfTheTheme(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        self::assertSame('application', trim($twig->render('probe.html.twig')), 'demo/templates/probe.html.twig against demo/templates/theme/probe.html.twig.');
        self::assertSame('theme only', trim($twig->render('probe-theme-only.html.twig')));
    }
}

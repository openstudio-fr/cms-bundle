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
        self::assertTrue($twig->getLoader()->exists('@OpenStudioCms/front/consent.html.twig'));
        self::assertTrue($twig->getLoader()->exists('@OpenStudioCms/default-theme/base.html.twig'));
    }

    public function testTheBundleRegistersItsOwnNamespaceOnItsTemplatesFolder(): void
    {
        $native = self::getContainer()->get('twig.loader.native_filesystem');
        self::assertInstanceOf(FilesystemLoader::class, $native);

        $paths = array_map(realpath(...), $native->getPaths('OpenStudioCms'));
        self::assertContains(realpath(\dirname(__DIR__, 3).'/templates'), $paths, 'TwigBundle gives the bundle `@OpenStudioCms` on its templates folder.');
    }

    public function testATemplateOfTheApplicationUnderTheBundleFolderReplacesTheTemplateOfTheBundle(): void
    {
        $native = self::getContainer()->get('twig.loader.native_filesystem');
        self::assertInstanceOf(FilesystemLoader::class, $native);

        // The demo has no `templates/bundles/` folder: the one TwigBundle looks for is made here and put first.
        $override = sys_get_temp_dir().'/openstudio-cms-override-'.bin2hex(random_bytes(4));
        mkdir($override.'/front', 0o777, true);
        file_put_contents($override.'/front/consent.html.twig', 'overridden by the application');

        try {
            $native->prependPath($override, 'OpenStudioCms');

            $twig = self::getContainer()->get('twig');
            self::assertInstanceOf(Environment::class, $twig);
            self::assertSame('overridden by the application', $twig->render('@OpenStudioCms/front/consent.html.twig'));
        } finally {
            unlink($override.'/front/consent.html.twig');
            rmdir($override.'/front');
            rmdir($override);
        }
    }

    public function testATemplateOfTheApplicationHidesTheSameTemplateOfTheTheme(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        self::assertSame('application', trim($twig->render('probe.html.twig')), 'demo/templates/probe.html.twig against demo/templates/theme/probe.html.twig.');
        self::assertSame('theme only', trim($twig->render('probe-theme-only.html.twig')));
    }
}

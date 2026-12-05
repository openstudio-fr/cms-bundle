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

namespace TheliaCMS\Tests\Integration\Theme;

use Thelia\Test\IntegrationTestCase;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * On Thelia the `templates/` folder of the module is read under two names: `@OpenStudioCms`, the one the templates of
 * the core are named by on every host, and `@TheliaCMSModule`, the one Thelia gives the module for its own templates.
 */
final class OpenStudioCmsNamespaceTest extends IntegrationTestCase
{
    public function testBothNamespacesExistOnTheTemplatesFolderOfTheModule(): void
    {
        $templates = realpath(\dirname(__DIR__, 3).'/templates');
        self::assertNotFalse($templates);

        foreach (['OpenStudioCms', 'TheliaCMSModule'] as $namespace) {
            $folders = [];

            foreach ($this->filesystemLoaders() as $loader) {
                foreach ($loader->getPaths($namespace) as $path) {
                    $folders[] = realpath($path);
                }
            }

            self::assertContains($templates, $folders, \sprintf('`@%s` is on the templates folder of the module.', $namespace));
        }
    }

    public function testBothNamesServeTheSameFileOfTheCore(): void
    {
        $loader = $this->twig()->getLoader();
        $core = $loader->getSourceContext('@OpenStudioCms/front/consent.html.twig');
        $module = $loader->getSourceContext('@TheliaCMSModule/front/consent.html.twig');

        self::assertSame($module->getPath(), $core->getPath());
        self::assertSame($module->getCode(), $core->getCode());
        self::assertStringEndsWith('/templates/front/consent.html.twig', $core->getPath());
    }

    public function testAScreenOfTheCoreIsFoundUnderTheNewName(): void
    {
        self::assertTrue($this->twig()->getLoader()->exists('@OpenStudioCms/backOffice/default-twig/pages/list.html.twig'));
    }

    /**
     * @return list<FilesystemLoader>
     */
    private function filesystemLoaders(): array
    {
        $loader = $this->twig()->getLoader();
        $loaders = $loader instanceof ChainLoader ? $loader->getLoaders() : [$loader];

        return array_values(array_filter($loaders, static fn (object $candidate): bool => $candidate instanceof FilesystemLoader));
    }

    private function twig(): Environment
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig;
    }
}

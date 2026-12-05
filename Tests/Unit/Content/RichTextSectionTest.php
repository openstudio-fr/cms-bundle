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

namespace OpenStudio\CmsBundle\Tests\Unit\Content;

use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Content\Theme\ComponentPropsReader;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSections;
use OpenStudio\CmsBundle\Tests\Support\InMemoryFrontTheme;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\UX\TwigComponent\ComponentRendererInterface;
use Twig\Environment;

final class RichTextSectionTest extends TestCase
{
    public function testFreeTextCarriesTheClassesTheThemeStylesWrittenTextWith(): void
    {
        $directory = sys_get_temp_dir().'/theliacms-theme-'.bin2hex(random_bytes(4));
        mkdir($directory.'/config', 0o777, true);

        try {
            file_put_contents($directory.'/config/theliacms.yaml', "sections:\n    richtext_class: wysiwyg wysiwyg-theme\n    components: []\n");

            self::assertSame(
                '<div class="cms-richtext wysiwyg wysiwyg-theme"><ol><li>Un</li></ol></div>',
                (new RichTextSection(null, $this->themeIn($directory)))->render(['html' => '<ol><li>Un</li></ol>'], 'fr_FR'),
                'Lists and headings take the look the theme gives written text.',
            );
        } finally {
            @unlink($directory.'/config/theliacms.yaml');
            @rmdir($directory.'/config');
            @rmdir($directory);
        }
    }

    public function testWithoutATheme(): void
    {
        self::assertSame('<div class="cms-richtext"><p>Texte</p></div>', (new RichTextSection())->render(['html' => '<p>Texte</p>'], 'fr_FR'));
    }

    private function themeIn(string $directory): ThemeComponentSections
    {
        $theme = new InMemoryFrontTheme([$directory]);

        return new ThemeComponentSections(
            $theme,
            new ComponentPropsReader($this->createStub(Environment::class), $this->createStub(UrlGeneratorInterface::class), $theme),
            new NullLogger(),
            $this->createStub(ComponentRendererInterface::class),
        );
    }
}

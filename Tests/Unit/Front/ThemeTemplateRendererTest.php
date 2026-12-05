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

namespace OpenStudio\CmsBundle\Tests\Unit\Front;

use OpenStudio\CmsBundle\Front\ThemeTemplateRenderer;
use PHPUnit\Framework\TestCase;
use OpenStudio\CmsBundle\Tests\Support\InMemoryFrontTheme;

/**
 * A block or a page is drawn by the template the theme ships for it, and by
 * the one the module names when the theme ships none.
 */
final class ThemeTemplateRendererTest extends TestCase
{
    public function testTheTemplateOfTheThemeIsDrawnWhenItShipsOne(): void
    {
        $renderer = $this->renderer();

        self::assertSame('theme block Ada', $renderer->render('block', '@Module/block.html.twig', ['who' => 'Ada']));
    }

    public function testTheTemplateOfTheModuleIsDrawnWhenTheThemeShipsNone(): void
    {
        $renderer = $this->renderer();

        self::assertSame('module other Ada', $renderer->render('other', '@Module/other.html.twig', ['who' => 'Ada']));
    }

    public function testATemplateAlreadyChosenIsDrawnAsItIs(): void
    {
        $renderer = $this->renderer();

        self::assertSame('theme block Grace', $renderer->renderTemplate('block.html.twig', ['who' => 'Grace']));
        self::assertSame('module other Grace', $renderer->renderTemplate('@Module/other.html.twig', ['who' => 'Grace']));
    }

    private function renderer(): ThemeTemplateRenderer
    {
        return new ThemeTemplateRenderer(new InMemoryFrontTheme(
            ['/themes/acme'],
            ['/themes/acme' => ['block.html.twig' => 'theme block {{ who }}']],
            ['@Module/block.html.twig' => 'module block {{ who }}', '@Module/other.html.twig' => 'module other {{ who }}'],
        ));
    }
}

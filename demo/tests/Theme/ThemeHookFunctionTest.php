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

/**
 * `theme_hook()` on a Symfony application: what the writers of a place print, the parameters handed to them, the
 * markup left as it is, nothing for a place no writer writes; and the default layout it is fired from.
 */
final class ThemeHookFunctionTest extends KernelTestCase
{
    public function testTheFunctionPrintsWhatTheWritersOfThePlaceWriteWithItsParameters(): void
    {
        self::assertSame('<b>Hello</b> Ada', $this->render("{{ theme_hook('probe.place', {who: 'Ada'}) }}"), 'The markup is not escaped, the parameters reach the writer.');
        self::assertSame('<b>Hello</b> nobody', $this->render("{{ theme_hook('probe.place') }}"), 'The parameters are optional.');
        self::assertSame('<b>Hello</b> &lt;i&gt;', $this->render("{{ theme_hook('probe.place', {who: '<i>'}) }}"));
    }

    public function testAPlaceNoWriterWritesPrintsNothing(): void
    {
        self::assertSame('[]', $this->render("[{{ theme_hook('layout.nowhere', {a: 1}) }}]"));
    }

    public function testTheDefaultLayoutHoldsTheBlocksTheModuleTemplatesFill(): void
    {
        $page = $this->render("{% extends 'base.html.twig' %}{% block title %}Un titre{% endblock %}{% block body_class %}cms-page{% endblock %}{% block body %}<main>Corps</main>{% endblock %}");

        self::assertStringContainsString('<title>Un titre</title>', $page);
        self::assertStringContainsString('<body class="cms-page">', $page);
        self::assertStringContainsString('<main>Corps</main>', $page);
    }

    private function render(string $template): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->createTemplate($template)->render();
    }
}

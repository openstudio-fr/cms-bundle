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

namespace App\Tests\Admin;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The minimal layout of the screens on a Symfony application, `@CmsAdmin/base.html.twig`: the blocks the screens
 * fill and the ones some of them override, the flash messages, the language of the screen, the form themes, the token
 * of the scripts, and the way a host draws its own back office instead.
 */
final class AdminLayoutTest extends KernelTestCase
{
    private const string SCREEN = <<<'TWIG'
        {% extends '@CmsAdmin/base.html.twig' %}
        {% block title %}Title of the screen{% endblock %}
        {% block body_testid %}screen-test{% endblock %}
        {% block head_extra %}<meta name="head-extra" content="1">{% endblock %}
        {% block content %}
            {% embed '@CmsAdmin/_page_header.html.twig' with { title: 'Header title' } %}
                {% block actions %}<a href="#" data-testid="action">An action</a>{% endblock %}
            {% endembed %}
            <p data-testid="content">Content {{ cms_admin_form_themes|join(',') }}</p>
        {% endblock %}
        {% block footer %}<footer data-testid="footer">Footer</footer>{% endblock %}
        {% block scripts_extra %}<script data-testid="scripts-extra"></script>{% endblock %}
        TWIG;

    protected function setUp(): void
    {
        self::bootKernel();
        $session = new Session(new MockArraySessionStorage());
        $session->getFlashBag()->add('success', 'Saved.');
        $session->getFlashBag()->add('error', 'Refused.');
        $request = Request::create('/admin/cms/tags');
        $request->setLocale('fr_FR');
        $request->setSession($session);
        $stack = self::getContainer()->get(RequestStack::class);
        \assert($stack instanceof RequestStack);
        $stack->push($request);
    }

    public function testEveryBlockOfTheScreenLandsWhereTheScreenPutIt(): void
    {
        $html = $this->render(self::SCREEN);

        self::assertStringContainsString('<title>Title of the screen</title>', $html);
        self::assertStringContainsString('<body data-testid="screen-test">', $html);
        self::assertStringContainsString('<meta name="head-extra" content="1">', $html);
        self::assertStringContainsString('<h1 class="cms-admin-header__title">Header title</h1>', $html);
        self::assertStringContainsString('data-testid="action"', $html);
        self::assertStringContainsString('data-testid="content"', $html);
        self::assertStringContainsString('data-testid="footer"', $html);
        self::assertStringContainsString('data-testid="scripts-extra"', $html);
        self::assertSame(1, substr_count($html, '<h1'));
    }

    public function testTheLanguageOfTheScreenIsTheOneOfTheRequestInBcp47(): void
    {
        self::assertStringContainsString('<html lang="fr-FR"', $this->render(self::SCREEN));
    }

    public function testTheFlashMessagesAreShownAsAlertsAndAnErrorAsDanger(): void
    {
        $html = $this->render(self::SCREEN);

        self::assertStringContainsString('class="alert alert-success" role="alert" data-testid="bo-flash-success">Saved.', $html);
        self::assertStringContainsString('class="alert alert-danger" role="alert" data-testid="bo-flash-error">Refused.', $html);
    }

    public function testTheFormThemesAreTheBootstrapOnesOfTheTwigBridge(): void
    {
        self::assertStringContainsString('Content bootstrap_5_layout.html.twig<', preg_replace('/\s+/', ' ', $this->render(self::SCREEN)) ?? '');
    }

    public function testTheTokenOfTheScriptsIsTheOneOfTheWrites(): void
    {
        $html = $this->render('{% extends \'@CmsAdmin/base.html.twig\' %}{% block content %}<i data-token="{{ cms_admin_token() }}"></i>{% endblock %}');

        preg_match('/name="bo-token" content="([^"]+)"/', $html, $meta);
        preg_match('/data-token="([^"]+)"/', $html, $field);
        self::assertNotEmpty($meta[1] ?? '');
        self::assertNotEmpty($field[1] ?? '');
        self::assertTrue(self::getContainer()->get('security.csrf.token_manager')->isTokenValid(new \Symfony\Component\Security\Csrf\CsrfToken('openstudio_cms', $meta[1])), 'The token of the scripts is a genuine one.');
    }

    public function testTheBlocksSomeScreensOverrideAreThere(): void
    {
        $html = $this->render('{% extends \'@CmsAdmin/base.html.twig\' %}{% block side_nav %}<nav data-testid="own-nav"></nav>{% endblock %}{% block top_nav %}<header data-testid="own-top"></header>{% endblock %}{% block flash %}{% endblock %}');

        self::assertStringContainsString('data-testid="own-nav"', $html);
        self::assertStringContainsString('data-testid="own-top"', $html);
        self::assertStringNotContainsString('role="alert"', $html);
        self::assertStringNotContainsString('data-testid="bo-nav-cms"', $html);

        $body = $this->render('{% extends \'@CmsAdmin/base.html.twig\' %}{% block body %}<div data-testid="own-body"></div>{% endblock %}');
        self::assertStringContainsString('<body data-testid="bo-page"><div data-testid="own-body"></div>', preg_replace('/>\s+</', '><', $body) ?? '');
    }

    public function testAHostThatDrawsItsOwnBackOfficeWinsByAPathOfItsOwn(): void
    {
        $directory = sys_get_temp_dir().'/cms-admin-layout-'.bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory.'/base.html.twig', '<host-layout>{% block content %}{% endblock %}</host-layout>');

        try {
            $native = self::getContainer()->get('twig.loader.native_filesystem');
            self::assertInstanceOf(FilesystemLoader::class, $native);
            $native->addPath($directory, 'CmsAdmin');

            self::assertSame('<host-layout>mine</host-layout>', $this->render('{% extends \'@CmsAdmin/base.html.twig\' %}{% block content %}mine{% endblock %}'));
        } finally {
            (new Filesystem())->remove($directory);
        }
    }

    private function render(string $template): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->createTemplate($template)->render();
    }
}

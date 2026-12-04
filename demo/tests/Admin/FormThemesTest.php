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

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The parameter `openstudio_cms.admin_form_themes`: a host that sets it sees its themes applied to a screen, a host that
 * does not keeps the Bootstrap 5 theme.
 */
final class FormThemesTest extends WebTestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['DEMO_FORM_THEMES'], $_ENV['DEMO_FORM_THEMES']);
        putenv('DEMO_FORM_THEMES');

        parent::tearDown();
    }

    public function testAHostThatSetsTheParameterSeesItsThemeOnTheTagsScreen(): void
    {
        self::ensureKernelShutdown();
        $_SERVER['DEMO_FORM_THEMES'] = $_ENV['DEMO_FORM_THEMES'] = 'form-themes/marked_fields.html.twig';
        putenv('DEMO_FORM_THEMES=form-themes/marked_fields.html.twig');

        $screen = $this->openTags();

        self::assertGreaterThan(0, $screen->filterXPath('//*[@data-testid="themed-field"]')->count(), 'The field of the form is drawn by the theme of the host.');
        self::assertGreaterThan(0, $screen->filterXPath('//input[@name="page_tag[name]"]')->count());
    }

    public function testAHostThatDoesNotSetItKeepsTheBootstrapTheme(): void
    {
        self::ensureKernelShutdown();

        $screen = $this->openTags();

        self::assertSame(0, $screen->filterXPath('//*[@data-testid="themed-field"]')->count());
        self::assertGreaterThan(0, $screen->filterXPath('//input[@name="page_tag[name]"][contains(@class, "form-control")]')->count(), 'The Bootstrap 5 theme draws the field.');
    }

    private function openTags(): \Symfony\Component\DomCrawler\Crawler
    {
        $client = self::createClient();
        \assert($client instanceof KernelBrowser);
        $client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_CMS_ADMIN']), 'main');

        $crawler = $client->request('GET', '/admin/cms/tags');
        self::assertResponseIsSuccessful();

        return $crawler;
    }
}

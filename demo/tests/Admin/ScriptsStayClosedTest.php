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

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The scripts screen is moved to the core and imported, and stays closed to everybody (`CmsAdminGuard::HIDDEN_PREFIXES`):
 * every path under it answers 404, like `HiddenScreensTest` on Thelia, whoever asks.
 */
final class ScriptsStayClosedTest extends WebTestCase
{
    use ScreenHost;

    protected function setUp(): void
    {
        $this->startScreenHost();
    }

    public function testEveryPathOfTheScriptsScreenAnswers404ToAnAdministrator(): void
    {
        foreach (['GET /admin/cms/scripts', 'GET /admin/cms/scripts/new', 'GET /admin/cms/scripts/1', 'POST /admin/cms/scripts', 'POST /admin/cms/scripts/1/delete', 'GET /admin/cms/scripts/consent'] as $request) {
            [$method, $path] = explode(' ', $request);

            self::assertSame(404, $this->sendRequest($method, $path), $request);
        }
    }

    public function testTheNavigationDoesNotOfferIt(): void
    {
        $links = $this->openScreen('/admin/cms/tags')->filterXPath('//*[@data-testid="bo-nav-cms"]//a[contains(@href, "/scripts")]');

        self::assertSame(0, $links->count());
    }
}

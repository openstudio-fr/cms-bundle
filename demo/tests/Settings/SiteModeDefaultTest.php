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

namespace App\Tests\Settings;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Settings\SiteMode;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * A Symfony host has no shop: a site nobody told the mode of is a showcase, and `cms_is_showcase()` says so to a theme;
 * what is stored wins (Thelia answers `commerce` by default: `CmsSettingsTest`).
 */
final class SiteModeDefaultTest extends KernelTestCase
{
    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM cms_setting');
    }

    protected function tearDown(): void
    {
        $this->connection()->executeStatement('DELETE FROM cms_setting');
        parent::tearDown();
    }

    public function testASiteNobodyConfiguredIsAShowcaseAndTheThemeCanAsk(): void
    {
        self::assertSame(SiteMode::Showcase, $this->settings()->siteMode());
        self::assertTrue($this->settings()->isShowcase());
        self::assertSame('showcase', $this->render('{{ cms_is_showcase() ? "showcase" : "shop" }}'));
    }

    public function testWhatIsStoredWins(): void
    {
        $this->store()->set(CmsSettings::SITE_MODE, 'commerce');

        self::assertSame(SiteMode::Commerce, $this->settings()->siteMode());
        self::assertSame('shop', $this->render('{{ cms_is_showcase() ? "showcase" : "shop" }}'));

        $this->store()->set(CmsSettings::SITE_MODE, 'vitrine');

        self::assertSame('showcase', $this->render('{{ cms_is_showcase() ? "showcase" : "shop" }}'));
    }

    public function testTheHomePageIsKnownToTheThemeByItsId(): void
    {
        $this->store()->set(CmsSettings::HOME_PAGE, '7');

        self::assertSame('yes|no|no|no', $this->render('{{ cms_is_home(7) ? "yes" : "no" }}|{{ cms_is_home(8) ? "yes" : "no" }}|{{ cms_is_home(null) ? "yes" : "no" }}|{{ cms_is_home(0) ? "yes" : "no" }}'));

        $this->store()->set(CmsSettings::HOME_PAGE, '');

        self::assertSame('no|no', $this->render('{{ cms_is_home(7) ? "yes" : "no" }}|{{ cms_is_home(0) ? "yes" : "no" }}'), 'No home page set: no page is the home page, whatever the id.');
    }

    public function testTheIconOfTheSiteIsOfferedOnlyWhenOneExists(): void
    {
        self::assertSame('none', $this->render('{{ cms_site_icon() ?? "none" }}'));
    }

    private function render(string $template): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->createTemplate($template)->render([]);
    }

    private function settings(): CmsSettings
    {
        $settings = self::getContainer()->get('test.'.CmsSettings::class);
        self::assertInstanceOf(CmsSettings::class, $settings);

        return $settings;
    }

    private function store(): SettingStore
    {
        $store = self::getContainer()->get('test.'.SettingStore::class);
        self::assertInstanceOf(SettingStore::class, $store);

        return $store;
    }

    private function connection(): Connection
    {
        self::bootKernel();
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

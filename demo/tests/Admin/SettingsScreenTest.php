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

use OpenStudio\CmsBundle\Consent\ConsentSettings;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicySettings;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use TheliaCMS\Tests\Contract\Admin\SettingsScreenContract;

/**
 * The settings screen on a Symfony application, in the minimal layout of the bundle: the contract of the screen, and what
 * is this host's own: no shop and no generator, so no site mode and no AI card, nothing of either saved, and no link to a
 * screen the host does not have.
 */
final class SettingsScreenTest extends WebTestCase
{
    use ScreenHost;
    use SettingsScreenContract;

    protected function setUp(): void
    {
        $this->startScreenHost();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    public function testThereIsNoSiteModeAndNoCardOfTheGenerator(): void
    {
        $screen = $this->openScreen(self::SETTINGS);

        self::assertSame(0, $screen->filterXPath('//*[contains(@name, "siteMode")]')->count());
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-settings-generator"]')->count());
        self::assertSame(0, $screen->filterXPath('//*[contains(@name, "generator") or contains(@name, "aiLabel") or contains(@name, "textMaxTokens")]')->count());
        self::assertSame(0, $screen->filterXPath('//a[contains(@href, "/ai/")]')->count());
        self::assertSame(1, $screen->filterXPath('//form[@name="cms_settings"]')->count(), 'The rest of the screen is there.');
    }

    public function testAModeAndGeneratorValuesPostedAnywayAreRefusedAndNeitherReadNorSaved(): void
    {
        $form = $this->openScreen(self::SETTINGS)->filterXPath('//form[@name="cms_settings"]')->form();
        $values = $form->getPhpValues();
        $values['cms_settings']['siteMode'] = 'commerce';
        $values['cms_settings']['generatorMaxTokens'] = '5000';
        $values['cms_settings']['aiLabel'] = '1';

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $values), 'Fields the form does not have are refused.');

        self::assertNull($this->store()->get(CmsSettings::SITE_MODE), 'The mode is not written: the default of the host stays.');
        self::assertTrue($this->settings()->isShowcase());
        self::assertNull($this->store()->get('generator_max_tokens'));
        self::assertNull($this->store()->get('generator_ai_label'));
    }

    public function testNoLinkLeadsToAScreenTheHostDoesNotHave(): void
    {
        $screen = $this->openScreen(self::SETTINGS);

        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-settings-page-types"]')->count());
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-settings-header-zone"]')->count());
        self::assertSame(0, $screen->filterXPath('//a[contains(@href, "/admin/cms/pages")]')->count());
    }

    public function testThePagesAreTypedAsNumbersWhereThereIsNoPickerSource(): void
    {
        $screen = $this->openScreen(self::SETTINGS);

        self::assertSame(2, $screen->filterXPath('//input[@name="cms_settings[notFoundPageId]" or @name="cms_settings[maintenancePageId]"][@type="number"]')->count());
        self::assertSame(0, $screen->filterXPath('//input[@data-cms-picker]')->count());
        self::assertSame(0, $this->openScreen(self::SETTINGS)->filterXPath('//script[@data-cms-record-picker-messages]')->count(), 'The script of the picker is not loaded without a source to search.');
    }

    public function testTheSettingsAreInTheNavigationAndTheLinkOfTheSkillsListResolves(): void
    {
        $screen = $this->openScreen(self::SETTINGS);
        self::assertSame(1, $screen->filterXPath('//nav//a[@href="/admin/cms/settings"]')->count(), 'The entry of the navigation.');

        $skills = $this->openScreen('/admin/cms/skills');
        self::assertGreaterThan(0, $skills->filterXPath('//main//a[@href="/admin/cms/settings"]')->count(), 'The skills list links to the settings.');
    }

    public function testAnAnonymousVisitorIsSentToTheSignIn(): void
    {
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', self::SETTINGS, [], [], ['HTTP_ACCEPT' => 'text/html']);

        self::assertResponseRedirects('/login?_target_path=/admin/cms/settings');
    }

    protected function pageRows(): PageRows
    {
        $rows = self::getContainer()->get('test.'.PageRows::class);
        self::assertInstanceOf(PageRows::class, $rows);

        return $rows;
    }

    protected function settings(): CmsSettings
    {
        $settings = self::getContainer()->get('test.'.CmsSettings::class);
        self::assertInstanceOf(CmsSettings::class, $settings);

        return $settings;
    }

    protected function contentSecurityPolicy(): ContentSecurityPolicySettings
    {
        return new ContentSecurityPolicySettings($this->store(), new ConsentSettings($this->store()));
    }

    protected function visitAnonymouslyFrom(string $address, string $path): int
    {
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $path, [], [], ['REMOTE_ADDR' => $address]);

        return $this->client->getResponse()->getStatusCode();
    }

    private function store(): SettingStore
    {
        $store = self::getContainer()->get('test.'.SettingStore::class);
        self::assertInstanceOf(SettingStore::class, $store);

        return $store;
    }

    private function clean(): void
    {
        foreach ([DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_setting'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}

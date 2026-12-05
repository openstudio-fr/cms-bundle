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

namespace OpenStudio\CmsBundle\Tests\Contract\Admin;

use OpenStudio\CmsBundle\Http\ContentSecurityPolicyMode;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicySettings;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;

/**
 * The settings screen, requested over HTTP through the whole kernel by an administrator: the 404 page, the maintenance
 * (and what a visitor of the site then gets), the bin, the shared cache, the policy of content security, the values the
 * validator refuses, the right to see that is not the right to change, the activity log. What only a shop has (the site
 * mode and what follows it, the profile of editors, the card of the generator) stays in the test of its host.
 */
trait SettingsScreenContract
{
    private const string SETTINGS = '/admin/cms/settings';

    abstract protected function openScreen(string $url): Crawler;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    abstract protected function lastScreen(): Crawler;

    abstract protected function followTheRedirect(): Crawler;

    abstract protected function signInWithAccess(string $resource, AccessLevel $access): void;

    abstract protected function pageRows(): PageRows;

    /** The settings as they are stored now (read again, never the copy of an earlier read). */
    abstract protected function settings(): CmsSettings;

    abstract protected function contentSecurityPolicy(): ContentSecurityPolicySettings;

    /** The status a visitor of the site who is not signed in, coming from this address, gets on a path of the site. */
    abstract protected function visitAnonymouslyFrom(string $address, string $path): int;

    abstract protected function beginActivityLog(): void;

    /** @return list<array{action: string, message: string, resource: string}> */
    abstract protected function activityLogged(): array;

    public function testTheNotFoundPageIsSetThenCleared(): void
    {
        $page = $this->pageRows()->create(new NewPage());
        self::assertNull($this->settings()->notFoundPageId());

        $form = $this->theForm();
        $form['cms_settings[notFoundPageId]'] = (string) $page;
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame($page, $this->settings()->notFoundPageId());
        self::assertSame((string) $page, $this->followTheRedirect()->filterXPath('//input[@name="cms_settings[notFoundPageId]"]')->attr('value'), 'The screen shows the page as saved.');

        $form = $this->theForm();
        $form['cms_settings[notFoundPageId]'] = '';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertNull($this->settings()->notFoundPageId());
    }

    public function testAPageThatDoesNotExistOrIsInTheBinIsNotAcceptedAsTheNotFoundPage(): void
    {
        $binned = $this->pageRows()->create(new NewPage());
        $this->pageRows()->moveToBin([$binned], null);

        foreach ([999999999, $binned] as $refused) {
            $form = $this->theForm();
            $form['cms_settings[notFoundPageId]'] = (string) $refused;
            $form['cms_settings[maintenancePageId]'] = (string) $refused;

            self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()), (string) $refused);
            self::assertGreaterThan(0, $this->lastScreen()->filterXPath($this->errorXPath())->count());
            self::assertNull($this->settings()->notFoundPageId());
            self::assertNull($this->settings()->maintenancePageId());
        }
    }

    public function testMaintenanceClosesTheSiteToAVisitorOutsideTheAllowlistAndReopensIt(): void
    {
        $page = $this->pageRows()->create(new NewPage());
        self::assertFalse($this->settings()->isMaintenanceActive());

        $form = $this->theForm();
        $this->tick($form, 'cms_settings[maintenanceActive]');
        $form['cms_settings[maintenancePageId]'] = (string) $page;
        $form['cms_settings[maintenanceAllowlist]'] = "203.0.113.0/24\n2001:db8::1";
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $settings = $this->settings();
        self::assertTrue($settings->isMaintenanceActive());
        self::assertSame($page, $settings->maintenancePageId());
        self::assertSame(['203.0.113.0/24', '2001:db8::1'], $settings->maintenanceAllowlist());
        self::assertSame(503, $this->visitAnonymouslyFrom('198.51.100.7', '/a-page-of-the-site'), 'A visitor outside the list gets the closed site.');
        self::assertNotSame(503, $this->visitAnonymouslyFrom('203.0.113.5', '/a-page-of-the-site'), 'An address of the list sees the site.');
    }

    public function testMaintenanceSwitchedOffOpensTheSiteAgain(): void
    {
        $form = $this->theForm();
        $this->tick($form, 'cms_settings[maintenanceActive]');
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertTrue($this->settings()->isMaintenanceActive());

        $form = $this->theForm();
        self::assertTrue($form['cms_settings[maintenanceActive]']->hasValue(), 'The box shows the site closed.');
        $this->untick($form, 'cms_settings[maintenanceActive]');
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertFalse($this->settings()->isMaintenanceActive());
        self::assertNotSame(503, $this->visitAnonymouslyFrom('198.51.100.7', '/a-page-of-the-site'));
    }

    public function testAnAddressThatIsNotAnAddressIsRefusedBeforeTheSiteIsClosed(): void
    {
        $form = $this->theForm();
        $this->tick($form, 'cms_settings[maintenanceActive]');
        $form['cms_settings[maintenanceAllowlist]'] = "203.0.113.9\nnot-an-address";

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertStringContainsString('not-an-address', $this->lastScreen()->filterXPath($this->errorXPath())->text(''));
        self::assertFalse($this->settings()->isMaintenanceActive(), 'Nothing is saved: the site stays open.');
    }

    public function testTheBinRetentionIsTheDefaultWhenEmptyAndKeepsPagesWhenZero(): void
    {
        $default = $this->settings()->trashRetentionDays();

        foreach (['90' => 90, '0' => 0, '' => $default] as $typed => $expected) {
            $form = $this->theForm();
            $form['cms_settings[trashRetentionDays]'] = (string) $typed;
            self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()), 'typed "'.$typed.'"');
            self::assertSame($expected, $this->settings()->trashRetentionDays(), 'typed "'.$typed.'"');
        }
    }

    public function testSavingSaysSoAndTheScreenShowsWhatWasSaved(): void
    {
        $form = $this->theForm();
        $form['cms_settings[maintenanceAllowlist]'] = '203.0.113.9';
        $form['cms_settings[trashRetentionDays]'] = '45';
        $form['cms_settings[httpCacheTtl]'] = '120';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $shown = $this->followTheRedirect();

        self::assertStringContainsString('Settings saved.', $shown->filterXPath('//*[@role="alert"]')->text(''));
        self::assertSame('203.0.113.9', trim($shown->filterXPath('//textarea[@name="cms_settings[maintenanceAllowlist]"]')->text('')));
        self::assertSame('45', $shown->filterXPath('//input[@name="cms_settings[trashRetentionDays]"]')->attr('value'));
        self::assertSame('120', $shown->filterXPath('//input[@name="cms_settings[httpCacheTtl]"]')->attr('value'));
    }

    public function testTheScreenTellsTheAdministratorWhichAddressTheyConnectFrom(): void
    {
        self::assertStringContainsString('You are connecting from 127.0.0.1', $this->openScreen(self::SETTINGS)->filterXPath('//main')->text(''));
    }

    public function testTheSharedCacheLifetimeIsSaved(): void
    {
        $form = $this->theForm();
        $form['cms_settings[httpCacheTtl]'] = '600';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame(600, $this->settings()->httpCacheTtl());
        self::assertSame('600', $this->followTheRedirect()->filterXPath('//input[@name="cms_settings[httpCacheTtl]"]')->attr('value'));

        $form = $this->theForm();
        $form['cms_settings[httpCacheTtl]'] = '0';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame(0, $this->settings()->httpCacheTtl());
    }

    public function testTheModeAndTheHostsOfTheContentSecurityPolicyAreSaved(): void
    {
        $form = $this->theForm();
        $form['cms_settings[cspMode]'] = ContentSecurityPolicyMode::Enforce->value;
        $form['cms_settings[cspHosts]'] = "https://cdn.example.com\nhttps://*.example.org";
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $policy = $this->contentSecurityPolicy();
        self::assertSame(ContentSecurityPolicyMode::Enforce, $policy->mode());
        self::assertSame(['https://cdn.example.com', 'https://*.example.org'], $policy->hosts());
        $shown = $this->followTheRedirect();
        self::assertSame(ContentSecurityPolicyMode::Enforce->value, $shown->filterXPath('//select[@name="cms_settings[cspMode]"]/option[@selected]')->attr('value'));

        $form = $this->theForm();
        $form['cms_settings[cspMode]'] = ContentSecurityPolicyMode::Off->value;
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame(ContentSecurityPolicyMode::Off, $this->contentSecurityPolicy()->mode());
    }

    public function testAHostThatIsNotOneIsRefused(): void
    {
        $form = $this->theForm();
        $form['cms_settings[cspMode]'] = ContentSecurityPolicyMode::Enforce->value;
        $form['cms_settings[cspHosts]'] = "https://cdn.example.com\n'unsafe-inline'";

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertStringContainsString("'unsafe-inline'", $this->lastScreen()->filterXPath($this->errorXPath())->text(''));
        self::assertNotSame(ContentSecurityPolicyMode::Enforce, $this->contentSecurityPolicy()->mode(), 'Nothing is saved.');
    }

    public function testValuesOutOfRangeAreRefusedByTheValidatorAndNothingIsSaved(): void
    {
        foreach (['trashRetentionDays' => ['-1', '99999'], 'httpCacheTtl' => ['-5', '999999']] as $field => $values) {
            foreach ($values as $value) {
                $form = $this->theForm();
                $form['cms_settings['.$field.']'] = $value;
                $form['cms_settings[maintenanceActive]']->setValue('1');

                self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()), $field.' '.$value);
                self::assertGreaterThan(0, $this->lastScreen()->filterXPath($this->errorXPath())->count(), $field.' '.$value);
                self::assertFalse($this->settings()->isMaintenanceActive(), 'The whole form is refused: '.$field.' '.$value);
            }
        }
    }

    public function testSeeingTheSettingsIsNotTheRightToChangeThem(): void
    {
        self::assertSame(1, $this->openScreen(self::SETTINGS)->filterXPath('//*[@data-testid="cms-settings-submit"]')->count(), 'An administrator saves.');
        $this->signInWithAccess('admin.cms.settings', AccessLevel::View);

        $screen = $this->openScreen(self::SETTINGS);
        self::assertSame(1, $screen->filterXPath('//form[@name="cms_settings"]')->count(), 'The settings are readable.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-settings-submit"]')->count(), 'No button to save for who may not.');
        $form = $screen->filterXPath('//form[@name="cms_settings"]')->form();
        $values = $form->getPhpValues();
        $values['cms_settings']['maintenanceActive'] = '1';
        $values['cms_settings']['httpCacheTtl'] = '777';

        self::assertSame(403, $this->sendRequest('POST', $form->getUri(), $values));

        self::assertFalse($this->settings()->isMaintenanceActive());
        self::assertNotSame(777, $this->settings()->httpCacheTtl());
    }

    public function testSavingIsLoggedUnderTheRightOfTheSettings(): void
    {
        $this->beginActivityLog();

        $form = $this->theForm();
        $this->tick($form, 'cms_settings[maintenanceActive]');
        $this->sendRequest('POST', $form->getUri(), $form->getPhpValues());

        $entries = $this->activityLogged();
        self::assertCount(1, $entries);
        self::assertSame('UPDATE', $entries[0]['action']);
        self::assertStringContainsString('maintenance on', $entries[0]['message']);
        self::assertSame('admin.cms.settings', $entries[0]['resource']);
    }

    private function theForm(): Form
    {
        return $this->openScreen(self::SETTINGS)->filterXPath('//form[@name="cms_settings"]')->form();
    }

    private function tick(Form $form, string $name): void
    {
        $box = $form[$name];
        \assert($box instanceof ChoiceFormField);
        $box->tick();
    }

    private function untick(Form $form, string $name): void
    {
        $box = $form[$name];
        \assert($box instanceof ChoiceFormField);
        $box->untick();
    }

    private function errorXPath(): string
    {
        return '//*[contains(concat(" ", normalize-space(@class), " "), " invalid-feedback ") or contains(concat(" ", normalize-space(@class), " "), " form-error-message ")]';
    }
}

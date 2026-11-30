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

namespace App\Tests\Front;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * A closed site through the whole kernel: the firewall runs after the maintenance listener, so a request that carries
 * a session is decided once the firewall has said who is signed in.
 */
final class ClosedSiteSignedInTest extends WebTestCase
{
    private KernelBrowser $client;

    private int $page;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->clean();
        $this->page = $this->aPage();
        $this->settings()->set(CmsSettings::MAINTENANCE_ACTIVE, '1');
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    public function testAVisitorGets503OnAPageAndOnTheApi(): void
    {
        self::assertSame(503, $this->answerOf($this->pageUri()));
        self::assertSame(503, $this->answerOf($this->apiUri()));
        self::assertSame(['status' => 503], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    public function testASignedInAdministratorOfTheCmsSeesThePageAndTheApi(): void
    {
        $this->signIn(new InMemoryUser('admin', 'admin', ['ROLE_CMS_ADMIN']));

        self::assertSame(200, $this->answerOf($this->pageUri()));
        self::assertStringContainsString('Corps Atelier', (string) $this->client->getResponse()->getContent());
        self::assertSame(200, $this->answerOf($this->apiUri()));
    }

    public function testAnAdministratorWhoMayOnlyReadOneSectionSeesTheSite(): void
    {
        $this->signIn(new InMemoryUser('viewer-forms', 'viewer', ['ROLE_CMS_FORM_VIEW']));

        self::assertSame(200, $this->answerOf($this->pageUri()));
    }

    public function testASignedInAccountWithNoRightOnTheCmsGets503(): void
    {
        $this->signIn(new InMemoryUser('customer', 'customer', ['ROLE_USER']));

        self::assertSame(503, $this->answerOf($this->pageUri()));
        self::assertSame(503, $this->answerOf($this->apiUri()));
        self::assertSame(['status' => 503], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    public function testARequestWithASessionAndNobodySignedInGets503(): void
    {
        $this->client->getCookieJar()->set(new Cookie('MOCKSESSID', 'abc'));

        self::assertSame(503, $this->answerOf($this->pageUri()));
        self::assertSame(503, $this->answerOf($this->apiUri()));
    }

    public function testAnAddressOfTheAllowlistPassesWithoutASession(): void
    {
        $this->settings()->set(CmsSettings::MAINTENANCE_ALLOWLIST, '127.0.0.1');

        self::assertSame(200, $this->answerOf($this->pageUri()));
        self::assertSame(200, $this->answerOf($this->apiUri()));
    }

    public function testTheSettingsScreenStaysOpenToAnAdministrator(): void
    {
        $this->signIn(new InMemoryUser('admin', 'admin', ['ROLE_CMS_ADMIN']));

        self::assertSame(200, $this->answerOf('/admin/cms/settings'));
    }

    public function testTheSettingsAddressIsNotClosedToAVisitor(): void
    {
        self::assertNotSame(503, $this->answerOf('/admin/cms/settings'));
    }

    public function testAnAddressNothingAnswersGetsTheRouter404ForARequestWithASession(): void
    {
        $this->client->getCookieJar()->set(new Cookie('MOCKSESSID', 'abc'));
        self::assertSame(404, $this->answerOf('/nothing-here'));
        self::ensureKernelShutdown();

        $visitor = static::createClient();
        $visitor->request('GET', '/nothing-here');
        self::assertSame(503, $visitor->getResponse()->getStatusCode(), 'With no session the 503 is given at once.');
    }

    private function signIn(InMemoryUser $user): void
    {
        $this->client->loginUser($user, 'main');
    }

    private function answerOf(string $uri): int
    {
        $this->client->request('GET', $uri);

        return $this->client->getResponse()->getStatusCode();
    }

    private function pageUri(): string
    {
        return '/p'.$this->page.'-fr';
    }

    private function apiUri(): string
    {
        return '/api/cms/page?path=/p'.$this->page.'-fr';
    }

    private function aPage(): int
    {
        $connection = $this->connection();
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1]);
        $page = (int) $connection->lastInsertId();

        foreach (['fr_FR' => 'Atelier', 'en_US' => 'Workshop'] as $locale => $title) {
            $connection->insert(DbalPageRows::TEXTS, ['id' => $page, 'locale' => $locale, 'title' => $title]);
            $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $page, 'locale' => $locale, 'published_html' => '<p>Corps '.$title.'</p>', 'published_at' => '2026-01-02 10:00:00']);
            $addresses = self::getContainer()->get('test.'.PageAddresses::class);
            self::assertInstanceOf(PageAddresses::class, $addresses);
            $addresses->write($page, $locale, 'p'.$page.'-'.strtolower(substr($locale, 0, 2)));
        }

        return $page;
    }

    private function settings(): SettingStore
    {
        $store = self::getContainer()->get('test.'.SettingStore::class);
        self::assertInstanceOf(SettingStore::class, $store);

        return $store;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function clean(): void
    {
        foreach (['cms_menu_item_i18n', 'cms_menu_item', 'cms_menu_i18n', 'cms_menu', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', 'cms_setting'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}

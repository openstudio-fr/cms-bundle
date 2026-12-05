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
use OpenStudio\CmsBundle\Locale\LanguageAlternates;
use OpenStudio\CmsBundle\Page\Head\PageHead;
use OpenStudio\CmsBundle\Page\ServedPage;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use OpenStudio\CmsBundle\Tests\Contract\Front\HomeAndSwitcherContract;
use OpenStudio\CmsBundle\Tests\Contract\Front\PageServingContract;

/**
 * The pages of the site through the whole cycle of a Symfony application, over the tables of the bundle.
 * Every row of the contract is played; the site is French, then English (`demo/src/Kernel.php`), and the
 * framework `default_locale` is `en`, which names an active language: the root and the missing addresses
 * must still come in French.
 */
final class PageServingTest extends WebTestCase
{
    use HomeAndSwitcherContract;
    use PageServingContract;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM '.DbalPageContentRows::TABLE);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TEXTS);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
        $connection->executeStatement('DELETE FROM cms_address');
        $connection->executeStatement('DELETE FROM cms_setting');
    }

    public function testAPageServedNamesItselfOnTheRequestWithItsHead(): void
    {
        $page = $this->aPage(['fr_FR' => 'Atelier', 'en_US' => 'Workshop']);

        $this->visit('GET', '/'.$this->addresses[$page]['fr_FR']);

        $attributes = $this->client->getRequest()->attributes;
        self::assertSame($page, $attributes->get(ServedPage::PAGE));
        self::assertInstanceOf(PageHead::class, $attributes->get(ServedPage::HEAD));
        self::assertFalse($attributes->has(ServedPage::STAND_IN));
    }

    public function testTheStandInNamesItselfOnTheRequestWithItsHead(): void
    {
        $standIn = $this->aPage(['fr_FR' => 'Introuvable', 'en_US' => 'Not found']);
        $this->settingStore()->set(CmsSettings::NOT_FOUND_PAGE, (string) $standIn);

        $this->visit('GET', '/nulle-part');

        $attributes = $this->client->getRequest()->attributes;
        self::assertSame($standIn, $attributes->get(ServedPage::STAND_IN));
        self::assertSame($standIn, $attributes->get(ServedPage::PAGE));
        $head = $attributes->get(ServedPage::HEAD);
        self::assertInstanceOf(PageHead::class, $head);
        self::assertTrue($head->standIn);
    }

    public function testTheRedirectsOfASiteUnderASubfolderStayUnderIt(): void
    {
        $home = $this->aPage(['fr_FR' => 'Accueil', 'en_US' => 'Welcome']);
        $page = $this->aPage(['fr_FR' => 'Atelier', 'en_US' => 'Workshop']);
        $this->settingStore()->set(CmsSettings::HOME_PAGE, (string) $home);
        $server = ['SCRIPT_NAME' => '/sub/index.php', 'SCRIPT_FILENAME' => '/sub/index.php'];

        $this->client->request('GET', '/sub/'.$this->addresses[$home]['fr_FR'].'?utm=1', [], [], $server);
        self::assertSame('/sub', $this->client->getRequest()->getBaseUrl());
        self::assertSame(301, $this->client->getResponse()->getStatusCode());
        self::assertSame('/sub/', $this->client->getResponse()->headers->get('Location'), 'The home slug leaves for the root of the site, not of the host.');

        $this->client->request('GET', '/sub/'.$this->addresses[$page]['fr_FR'].'/?a=1', [], [], $server);
        self::assertSame(301, $this->client->getResponse()->getStatusCode());
        self::assertSame('http://localhost/sub/'.$this->addresses[$page]['fr_FR'].'?a=1', $this->client->getResponse()->headers->get('Location'));
    }

    protected function tearDown(): void
    {
        // The settings outlive the test (a closed site, a home page): the other tests of the suite read them.
        $this->connection()->executeStatement('DELETE FROM cms_setting');

        parent::tearDown();
    }

    protected function visit(string $method, string $uri, array $server = []): Response
    {
        if (isset($server['HTTP_COOKIE'])) {
            // The browser kit sends the cookies of its jar, not a header.
            [$name, $value] = explode('=', $server['HTTP_COOKIE'], 2);
            $this->client->getCookieJar()->set(new Cookie($name, $value));
            unset($server['HTTP_COOKIE']);
        }

        $this->client->request($method, $uri, [], [], $server);

        return $this->client->getResponse();
    }

    protected function visitInEnglish(string $uri): Response
    {
        // What a host's router does for a visitor in English: it gives the request its locale.
        $request = Request::create($uri);
        $request->attributes->set('_locale', 'en_US');

        $response = self::$kernel?->handle($request);
        self::assertNotNull($response);

        return $response;
    }

    protected function rootServesEnglish(): bool
    {
        return false;
    }

    protected function alternatesOf(?int $pageId, string $visitor): array
    {
        $stack = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $stack);
        $request = Request::create(null === $pageId ? '/an-application-route' : '/page');
        $request->attributes->set('_cms_locale', $visitor);

        if (null !== $pageId) {
            $request->attributes->set(ServedPage::PAGE, $pageId);
        }

        $stack->push($request);

        try {
            $alternates = self::getContainer()->get('test.'.LanguageAlternates::class);
            self::assertInstanceOf(LanguageAlternates::class, $alternates);

            return $alternates->all();
        } finally {
            $stack->pop();
        }
    }

    protected function sharesAVisitorWithNoSession(): bool
    {
        return true;
    }

    protected function sessionCookie(): string
    {
        return 'MOCKSESSID=abc';
    }

    protected function settingStore(): SettingStore
    {
        $store = self::getContainer()->get('test.'.SettingStore::class);
        self::assertInstanceOf(SettingStore::class, $store);

        return $store;
    }

    protected function storePage(array $columns = []): int
    {
        $this->connection()->insert(DbalPageRows::TABLE, $columns);

        return (int) $this->connection()->lastInsertId();
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $this->connection()->insert(DbalPageRows::TEXTS, ['id' => $pageId, 'locale' => $locale] + $columns);
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $this->connection()->insert(DbalPageContentRows::TABLE, ['page_id' => $pageId, 'locale' => $locale] + $columns);
    }

    protected function writeAddress(int $pageId, string $locale, string $address): void
    {
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);
        $addresses->write($pageId, $locale, $address);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

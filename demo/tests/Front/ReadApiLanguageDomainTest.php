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
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The menu of the read API asked with no `locale`, on a site where English has a domain of its own (`DEMO_ENGLISH_DOMAIN`, a
 * variant of the kernel: the default configuration of the demonstration gives no language a domain, so the visitor is
 * always the default language there and the case is not told from "the default language").
 */
final class ReadApiLanguageDomainTest extends WebTestCase
{
    private const string ENGLISH_HOST = 'en.demo.example';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $_SERVER['DEMO_ENGLISH_DOMAIN'] = $_ENV['DEMO_ENGLISH_DOMAIN'] = 'https://'.self::ENGLISH_HOST;
        putenv('DEMO_ENGLISH_DOMAIN=https://'.self::ENGLISH_HOST);

        $this->client = self::createClient();
        $this->clean();
        $this->aMenu();
    }

    protected function tearDown(): void
    {
        $this->clean();
        unset($_SERVER['DEMO_ENGLISH_DOMAIN'], $_ENV['DEMO_ENGLISH_DOMAIN']);
        putenv('DEMO_ENGLISH_DOMAIN');
        self::ensureKernelShutdown();

        parent::tearDown();
    }

    public function testAMenuAskedWithNoLocaleOnTheDomainOfEnglishIsGivenInEnglish(): void
    {
        $menu = $this->get('http://'.self::ENGLISH_HOST.'/api/cms/menus/domain-8f3');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame('en_US', $menu['locale']);
        self::assertSame('Contact us', $menu['items'][0]['label']);
        self::assertSame('Our plans', $menu['items'][0]['children'][0]['label']);
    }

    public function testTheSameMenuOnTheOtherHostIsGivenInTheDefaultLanguage(): void
    {
        $menu = $this->get('http://demo.example/api/cms/menus/domain-8f3');

        self::assertSame('fr_FR', $menu['locale']);
        self::assertSame('Contact', $menu['items'][0]['label']);
    }

    public function testALocaleAskedOnTheDomainOfEnglishWinsOverTheDomain(): void
    {
        $menu = $this->get('http://'.self::ENGLISH_HOST.'/api/cms/menus/domain-8f3?locale=fr_FR');

        self::assertSame('fr_FR', $menu['locale']);
        self::assertSame('Contact', $menu['items'][0]['label']);
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $uri): array
    {
        $this->client->request('GET', $uri);

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function aMenu(): void
    {
        $menus = self::getContainer()->get('test.'.MenuRows::class);
        self::assertInstanceOf(MenuRows::class, $menus);
        $menuId = $menus->addMenu('domain-8f3', '', true);
        $contact = $menus->addEntry($menuId, new MenuEntryValues(0, 1, 'url', null, 'https://example.com/contact', true), ['fr_FR' => 'Contact', 'en_US' => 'Contact us']);
        $menus->addEntry($menuId, new MenuEntryValues($contact, 1, 'url', null, 'https://example.com/plans'), ['fr_FR' => 'Nos offres', 'en_US' => 'Our plans']);
        $cache = self::getContainer()->get('test.'.MenuCache::class);
        self::assertInstanceOf(MenuCache::class, $cache);
        $cache->invalidate();
    }

    private function clean(): void
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        foreach (['cms_menu_item_i18n', 'cms_menu_item', 'cms_menu_i18n', 'cms_menu'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
    }
}

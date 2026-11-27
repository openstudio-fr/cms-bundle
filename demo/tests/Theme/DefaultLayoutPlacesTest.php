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

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Consent\ConsentSettings;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Page\Storage\NewPageContent;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Script\Storage\ScriptValues;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Zone\HeaderZone;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A page served through the whole HTTP cycle, drawn on the default layout of the bundle: every place sits where the
 * layout puts it. The page layout of the demonstration extends `base.html.twig` of the bundle.
 */
final class DefaultLayoutPlacesTest extends WebTestCase
{
    /** @var list<int> */
    private array $scriptIds = [];

    protected function setUp(): void
    {
        $_SERVER['DEMO_FOOTER_MENU'] = $_ENV['DEMO_FOOTER_MENU'] = '1';
        putenv('DEMO_FOOTER_MENU=1');
    }

    protected function tearDown(): void
    {
        $scripts = self::getContainer()->get('test.'.ScriptRows::class);

        foreach ($this->scriptIds as $id) {
            $scripts->remove($id);
        }

        $store = self::getContainer()->get('test.'.SettingStore::class);
        $store->delete(ConsentSettings::CLIENT_ID);
        $menus = self::getContainer()->get('test.'.MenuRows::class);
        $menu = $menus->menuOf('footer', '');

        if (null !== $menu) {
            $menus->clearEntries($menu->id);
            self::getContainer()->get('test.'.MenuCache::class)->invalidate();
        }

        $this->connection()->executeStatement('DELETE FROM '.DbalPageContentRows::TABLE.' WHERE page_id IN (SELECT id FROM '.DbalPageRows::TABLE.' WHERE content_kind = \'header\')');
        unset($_SERVER['DEMO_FOOTER_MENU'], $_ENV['DEMO_FOOTER_MENU']);
        putenv('DEMO_FOOTER_MENU');

        parent::tearDown();
    }

    public function testEachPlaceIsWrittenWhereTheLayoutPutsIt(): void
    {
        $client = self::createClient();
        $container = self::getContainer();
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM '.DbalPageContentRows::TABLE);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TEXTS);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
        $connection->executeStatement('DELETE FROM cms_address');

        // A page, in French.
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1]);
        $page = (int) $connection->lastInsertId();
        $connection->insert(DbalPageRows::TEXTS, ['id' => $page, 'locale' => 'fr_FR', 'title' => 'Atelier']);
        $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $page, 'locale' => 'fr_FR', 'published_html' => '<p>CORPS_DE_PAGE</p>', 'published_at' => '2026-01-02 10:00:00']);
        $container->get('test.'.PageAddresses::class)->write($page, 'fr_FR', 'atelier');

        // Consent, a script in each placement, a published header zone, the footer menu with an entry.
        $container->get('test.'.SettingStore::class)->set(ConsentSettings::CLIENT_ID, 'a1b2c3');
        $scripts = $container->get('test.'.ScriptRows::class);

        foreach (['head' => 'SCRIPT_HEAD', 'body_top' => 'SCRIPT_TOP', 'body_bottom' => 'SCRIPT_BOTTOM'] as $placement => $mark) {
            $this->scriptIds[] = $scripts->add(new ScriptValues($mark, $placement, null, true, '<script>'.$mark.'();</script>', null), null);
        }

        $zone = $container->get('test.'.HeaderZone::class)->ensure();
        $contents = $container->get('test.'.PageContentRows::class);
        $contents->create(new NewPageContent($zone->id, 'fr_FR', draftHtml: '<p>ZONE_ENTETE</p>'));
        $contents->publish($zone->id, 'fr_FR', new ContentSnapshot(null, '<p>ZONE_ENTETE</p>', null));

        $menus = $container->get('test.'.MenuRows::class);
        $menu = $menus->menuOf('footer', '');
        $menuId = null === $menu ? $menus->addMenu('footer', '', true) : $menu->id;
        $menus->clearEntries($menuId);
        $menus->addEntry($menuId, new MenuEntryValues(0, 1, 'url', null, 'https://example.com/contact'), ['fr_FR' => 'LIEN_PIED']);
        $container->get('test.'.MenuCache::class)->invalidate();

        $client->request('GET', '/atelier');
        self::assertResponseStatusCodeSame(200);
        $html = (string) $client->getResponse()->getContent();

        self::assertStringContainsString('<script>SCRIPT_HEAD();</script>', $html, 'The writers print markup, left as it is by the layout.');
        self::assertStringContainsString('<p>ZONE_ENTETE</p>', $html);

        $positions = [];

        foreach (['<meta charset', 'axeptioSettings', '<title', 'SCRIPT_HEAD', '/cms/blocks.css', '</head>', '<body', 'SCRIPT_TOP', '<header>', 'ZONE_ENTETE', '</header>', 'CORPS_DE_PAGE', '<footer>', 'LIEN_PIED', '</footer>', '/cms/embed.js', 'SCRIPT_BOTTOM', '</body>'] as $mark) {
            $at = strpos($html, $mark);
            self::assertNotFalse($at, $mark.' is on the page');
            $positions[$mark] = $at;
        }

        $previous = -1;

        foreach ($positions as $mark => $at) {
            self::assertGreaterThan($previous, $at, $mark.' is out of its place in the layout');
            $previous = $at;
        }
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

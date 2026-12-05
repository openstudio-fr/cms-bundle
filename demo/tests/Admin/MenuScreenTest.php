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

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Symfony\Menu\DbalMenuRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Tests\Contract\Admin\MenuScreenContract;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The menu screens on a Symfony application, in the minimal layout of the bundle: the contract of the screens, and what
 * is this host's own: the sign-in, who may see them, the navigation entry, the three kinds of target the host offers
 * (it has no catalogue), an entry stored with a kind of the catalogue, and the menu written on the screen drawn by the
 * front.
 */
final class MenuScreenTest extends WebTestCase
{
    use MenuScreenContract;
    use ScreenHost;

    protected function setUp(): void
    {
        $this->startScreenHost();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        unset($_SERVER['DEMO_FOOTER_MENU'], $_ENV['DEMO_FOOTER_MENU']);
        putenv('DEMO_FOOTER_MENU');

        parent::tearDown();
    }

    public function testTheNavigationOfTheHostOffersTheMenusAndTheScreenLightsItsOwnEntry(): void
    {
        $links = $this->openScreen(self::LIST)->filterXPath('//*[@data-testid="bo-nav-cms"]//a');
        $paths = $links->each(static fn (Crawler $link): string => (string) parse_url((string) $link->attr('href'), \PHP_URL_PATH));

        self::assertContains(self::LIST, $paths, 'The entry of the navigation.');
        self::assertSame(self::LIST, (string) parse_url((string) $this->lastScreen()->filterXPath('//*[@data-testid="bo-nav-cms"]//a[contains(concat(" ", normalize-space(@class), " "), " active ")]')->attr('href'), \PHP_URL_PATH));
    }

    public function testTheHostOffersThePageTheAddressAndTheHeadingAndNoKindOfTheCatalogue(): void
    {
        $menu = $this->createMenu('kinds', 'Kinds');

        $screen = $this->openScreen(self::LIST.'/'.$menu);
        $kinds = $screen->filterXPath('//select[@name="cms_menu_item[targetType]"]/option')->each(static fn (Crawler $option): string => (string) $option->attr('value'));

        self::assertSame(['page', 'url', 'none'], $kinds);

        foreach (['contentId', 'folderId', 'categoryId', 'productId'] as $field) {
            self::assertSame(0, $screen->filterXPath('//input[@name="cms_menu_item['.$field.']"]')->count(), $field.' has no field here.');
        }

        self::assertStringNotContainsString('admin/cms/partials/sources/products', $this->lastBody());

        // A kind the host does not offer cannot be sent either.
        $this->addEntry($menu, ['targetType' => 'product', 'label' => 'Forged']);
        self::assertSame(200, $this->lastStatus());
        self::assertSame([], $this->rows($menu));
    }

    public function testAnEntryStoredWithAKindOfTheCatalogueStillOpensAndIsRefusedUntilAnotherKindIsPicked(): void
    {
        $menu = $this->createMenu('stored', 'Stored');
        $rows = $this->service('test.'.MenuRows::class);
        self::assertInstanceOf(MenuRows::class, $rows);
        $entry = $rows->addEntry($menu, new MenuEntryValues(0, 1, 'product', 77), ['fr_FR' => 'Un produit', 'en_US' => 'A product']);
        $this->service('test.'.MenuCache::class)->invalidate();

        $list = $this->openScreen(self::LIST.'/'.$menu);
        self::assertStringContainsString('Its target no longer exists.', $list->filterXPath('//*[@data-testid="cms-menu-entry-'.$entry.'"]')->text(), 'The screen marks the target as missing, as the resolver does.');

        $edit = $this->openScreen(self::LIST.'/'.$menu.'/entries/'.$entry);
        self::assertSame('product', $edit->filterXPath('//select[@name="cms_menu_item[targetType]"]/option[@selected]')->attr('value'), 'The kind stays selected.');
        self::assertSame(['page', 'product', 'url', 'none'], $edit->filterXPath('//select[@name="cms_menu_item[targetType]"]/option')->each(static fn (Crawler $option): string => (string) $option->attr('value')));
        $number = $edit->filterXPath('//input[@name="cms_menu_item[productId]"]');
        self::assertSame('77', $number->attr('value'));
        self::assertNull($number->attr('data-cms-picker'), 'A number with no picker.');
        self::assertSame(0, $edit->filterXPath('//input[@name="cms_menu_item[contentId]"]')->count(), 'The other kinds stay out.');

        // Saved unchanged: refused.
        $this->submitItemForm(self::LIST.'/'.$menu.'/entries/'.$entry, []);
        self::assertSame(200, $this->lastStatus());
        self::assertStringContainsString('Nothing has this number any more', $this->lastScreen()->text());

        // Another kind picked: saved, and the catalogue kind is no longer offered.
        $this->submitItemForm(self::LIST.'/'.$menu.'/entries/'.$entry, ['targetType' => 'url', 'url' => '/replaced']);
        self::assertSame(302, $this->lastStatus());
        self::assertSame(['page', 'url', 'none'], $this->openScreen(self::LIST.'/'.$menu.'/entries/'.$entry)->filterXPath('//select[@name="cms_menu_item[targetType]"]/option')->each(static fn (Crawler $option): string => (string) $option->attr('value')));
    }

    public function testTheMenuWrittenOnTheScreenIsTheOneTheFrontDrawsAndAHiddenEntryIsNot(): void
    {
        self::ensureKernelShutdown();
        $_SERVER['DEMO_FOOTER_MENU'] = $_ENV['DEMO_FOOTER_MENU'] = '1';
        putenv('DEMO_FOOTER_MENU=1');
        $this->startScreenHost();

        $connection = $this->connection();
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1]);
        $page = (int) $connection->lastInsertId();
        $connection->insert(DbalPageRows::TEXTS, ['id' => $page, 'locale' => 'fr_FR', 'title' => 'Atelier']);
        $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $page, 'locale' => 'fr_FR', 'published_html' => '<p>CORPS</p>', 'published_at' => '2026-01-02 10:00:00']);
        $this->service('test.'.PageAddresses::class)->write($page, 'fr_FR', 'atelier');

        $menu = $this->createMenu('footer', 'Footer', 'fr_FR');
        $this->addEntry($menu, ['targetType' => 'url', 'url' => 'https://example.com/shown', 'label' => 'LIEN_AFFICHE'], 'fr_FR');
        $this->addEntry($menu, ['targetType' => 'url', 'url' => 'https://example.com/hidden', 'label' => 'LIEN_CACHE', 'visible' => null], 'fr_FR');
        $this->addEntry($menu, ['targetType' => 'page', 'pageId' => (string) $page, 'label' => 'LIEN_PAGE'], 'fr_FR');

        $this->client->request('GET', '/atelier');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('LIEN_AFFICHE', $html);
        self::assertStringContainsString('href="https://example.com/shown"', $html);
        self::assertStringContainsString('LIEN_PAGE', $html);
        self::assertStringNotContainsString('LIEN_CACHE', $html, 'A hidden entry is not drawn.');

        // Deleting the entry on the screen takes it off the page.
        $rows = array_column($this->rows($menu, 'fr_FR'), 'id', 'label');
        $this->sendRequest('POST', self::LIST.'/'.$menu.'/entries/'.$rows['LIEN_AFFICHE'].'/delete', ['_token' => $this->tokenOf(self::LIST.'/'.$menu)]);
        $this->client->request('GET', '/atelier');
        self::assertStringNotContainsString('LIEN_AFFICHE', (string) $this->client->getResponse()->getContent());
    }

    public function testALanguageWithAMenuOfItsOwnShowsItsCodeAndNoFlagImage(): void
    {
        $shared = $this->createMenu('flag', 'Flag', 'fr_FR');
        $this->detachFor($shared, 'en_US');

        $badge = $this->openScreen(self::LIST.'?edit_locale=fr_FR')->filterXPath('//*[@data-testid="cms-menu-locale-'.$shared.'-en_US"]');

        self::assertSame('EN', trim($badge->text()));
        self::assertSame(0, $badge->filterXPath('.//img')->count(), 'The bundle ships no flag.');
    }

    public function testAnAnonymousVisitorIsSentToTheSignIn(): void
    {
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', self::LIST, [], [], ['HTTP_ACCEPT' => 'text/html']);

        self::assertResponseRedirects('/login?_target_path='.self::LIST);
    }

    public function testAnAccountOfTheHostThatIsNoAdministratorOfTheCmsIsRefused(): void
    {
        $this->client->loginUser(new InMemoryUser('customer', 'customer', ['ROLE_USER']), 'main');

        $this->client->request('GET', self::LIST);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnEditorHasTheMenusAndAViewerOfThePagesHasNot(): void
    {
        $this->client->loginUser(new InMemoryUser('editor', 'editor', ['ROLE_CMS_EDITOR']), 'main');
        self::assertSame(200, $this->sendRequest('GET', self::LIST));

        $this->client->loginUser(new InMemoryUser('viewer', 'viewer', ['ROLE_CMS_PAGE_VIEW']), 'main');
        self::assertSame(403, $this->sendRequest('GET', self::LIST));
    }

    protected function lastStatus(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    protected function signInAsViewerOfTheMenus(): void
    {
        $this->client->loginUser(new InMemoryUser('viewer-menus', 'viewer', ['ROLE_CMS_MENU_VIEW']), 'main');
    }

    protected function givenAPage(string $title, bool $binned = false): int
    {
        $writer = $this->service('test.'.CmsPageWriter::class);
        self::assertInstanceOf(CmsPageWriter::class, $writer);
        $id = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: $title));

        if ($binned) {
            $writer->moveToTrash($id);
        }

        return $id;
    }

    private function clean(): void
    {
        foreach ([DbalMenuRows::LABELS, DbalMenuRows::ENTRIES, DbalMenuRows::TITLES, DbalMenuRows::TABLE, DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }

        $this->service('test.'.MenuCache::class)->invalidate();
    }
}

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

namespace App\Tests\Menu;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Menu\CmsMenuProvider;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\MenuTargetIssue;
use OpenStudio\CmsBundle\Menu\MenuTargetResolver;
use OpenStudio\CmsBundle\Menu\ResolvedTarget;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenuEntry;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Menu\MenuTargetResolverContract;

/**
 * What a menu entry resolves to on a Symfony application: a page, an address, a heading, and a point of the catalogue
 * (no shop here: the target is missing). The menu drops what it cannot link.
 */
final class MenuTargetResolverTest extends KernelTestCase
{
    use MenuTargetResolverContract;

    private int $menuId = 0;

    /** @var list<int> */
    private array $pages = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $menus = $this->menus();
        $menu = $menus->menuOf('footer', '');
        $this->menuId = null === $menu ? $menus->addMenu('footer', '', true) : $menu->id;
        $menus->clearEntries($this->menuId);
        $this->cache()->invalidate();
    }

    protected function tearDown(): void
    {
        $this->menus()->clearEntries($this->menuId);
        $this->cache()->invalidate();

        $connection = self::getContainer()->get('doctrine.dbal.default_connection');

        foreach ($this->pages as $id) {
            $connection->executeStatement('DELETE FROM cms_address WHERE page_id = ?', [$id]);
            $connection->executeStatement('DELETE FROM '.DbalPageRows::TABLE.' WHERE id = ?', [$id]);
        }

        parent::tearDown();
    }

    public function testAnEntryOnAPageLinksItInTheLanguageWhereItIsPublishedAndReportsItElsewhere(): void
    {
        $page = $this->storedPage(['fr_FR' => 'Atelier', 'en_US' => 'Workshop'], ['fr_FR']);

        $titled = $this->resolve(new MenuEntryValues(0, 1, 'page', $page));
        $labelled = $this->resolve(new MenuEntryValues(0, 2, 'page', $page), ['fr_FR' => 'Notre atelier']);
        $english = $this->resolve(new MenuEntryValues(0, 3, 'page', $page), [], 'en_US');

        self::assertNull($titled->issue);
        self::assertSame('Atelier', $titled->label, 'With no label of its own, the title of the page in the language.');
        self::assertStringEndsWith('/menu-'.$page.'-fr', (string) $titled->url);
        self::assertSame('Notre atelier', $labelled->label, 'The label of the entry wins over the title.');
        self::assertSame(MenuTargetIssue::TargetOffline, $english->issue, 'Not published in English: no link that answers 404.');
        self::assertNull($english->url);
        self::assertSame('Workshop', $english->label, 'The screen names what is offline, by its title in that language.');
    }

    public function testAPagePublishedInTwoLanguagesIsLinkedAndTitledInTheLanguageAsked(): void
    {
        $page = $this->storedPage(['fr_FR' => 'Atelier', 'en_US' => 'Workshop'], ['fr_FR', 'en_US']);

        $french = $this->resolve(new MenuEntryValues(0, 1, 'page', $page));
        $english = $this->resolve(new MenuEntryValues(0, 2, 'page', $page), [], 'en_US');

        self::assertSame('Atelier', $french->label);
        self::assertStringEndsWith('/menu-'.$page.'-fr', (string) $french->url);
        self::assertSame('Workshop', $english->label);
        self::assertStringEndsWith('/menu-'.$page.'-en', (string) $english->url);
    }

    public function testAnEntryOnTheCatalogueIsMissingWhateverTheKind(): void
    {
        foreach (['content', 'folder', 'category', 'product'] as $kind) {
            $target = $this->resolve(new MenuEntryValues(0, 1, $kind, 1), ['fr_FR' => 'Boutique']);

            self::assertSame(MenuTargetIssue::TargetMissing, $target->issue, $kind);
            self::assertNull($target->url, $kind);
        }
    }

    public function testTheMenuKeepsTheEntriesThatLinkAndDropsTheOnesThatPointAtTheCatalogue(): void
    {
        $this->menus()->addEntry($this->menuId, new MenuEntryValues(0, 1, 'url', null, 'https://example.com/a'), ['fr_FR' => 'Contact']);
        $this->menus()->addEntry($this->menuId, new MenuEntryValues(0, 2, 'product', 1), ['fr_FR' => 'Boutique']);
        $this->cache()->invalidate();

        $nodes = self::getContainer()->get('test.'.CmsMenuProvider::class)->menu('footer', 'fr_FR');

        self::assertSame(['Contact'], array_column($nodes, 'label'));
    }

    /**
     * @param array<string, string> $titles    by locale
     * @param list<string>          $published the languages the page is published in
     * @param array<string, mixed>  $columns
     */
    private function storedPage(array $titles, array $published, array $columns = []): int
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $connection->insert(DbalPageRows::TABLE, $columns + ['parent' => 0, 'visible' => 1]);
        $id = (int) $connection->lastInsertId();
        $this->pages[] = $id;

        foreach ($titles as $locale => $title) {
            $connection->insert(DbalPageRows::TEXTS, ['id' => $id, 'locale' => $locale, 'title' => $title]);

            if (\in_array($locale, $published, true)) {
                $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $id, 'locale' => $locale, 'published_html' => '<p>'.$title.'</p>', 'published_at' => '2026-01-02 10:00:00']);
            }

            self::getContainer()->get('test.'.PageAddresses::class)->write($id, $locale, 'menu-'.$id.'-'.strtolower(substr($locale, 0, 2)));
        }

        return $id;
    }

    protected function aPageInFrench(string $title, bool $visible = true): int
    {
        return $this->storedPage(['fr_FR' => $title], ['fr_FR'], ['visible' => $visible ? 1 : 0]);
    }

    protected function putInTheBin(int $pageId): void
    {
        self::getContainer()->get('doctrine.dbal.default_connection')->executeStatement('UPDATE '.DbalPageRows::TABLE.' SET deleted_at = ? WHERE id = ?', ['2026-01-02 10:00:00', $pageId]);
    }

    protected function resolveEntry(MenuEntryValues $values, array $labels, string $locale): ResolvedTarget
    {
        return $this->resolve($values, $labels, $locale);
    }

    /**
     * @param array<string, string> $labels
     */
    private function resolve(MenuEntryValues $values, array $labels = [], string $locale = 'fr_FR'): ResolvedTarget
    {
        $id = $this->menus()->addEntry($this->menuId, $values, $labels);
        $entry = $this->menus()->entry($this->menuId, $id);
        self::assertInstanceOf(StoredMenuEntry::class, $entry);

        return self::getContainer()->get('test.'.MenuTargetResolver::class)->resolve($entry, $locale);
    }

    private function menus(): MenuRows
    {
        return self::getContainer()->get('test.'.MenuRows::class);
    }

    private function cache(): MenuCache
    {
        return self::getContainer()->get('test.'.MenuCache::class);
    }
}

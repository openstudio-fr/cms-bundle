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

namespace OpenStudio\CmsBundle\Tests\Unit\Page;

use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\MenuTargetType;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Page\PageDescendants;
use OpenStudio\CmsBundle\Page\PageInvalidator;
use OpenStudio\CmsBundle\Page\ScheduledChanges;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Partial\Definition\PageListPartial;
use OpenStudio\CmsBundle\Partial\PartialCache;
use OpenStudio\CmsBundle\Partial\PartialFragmentRenderer;
use OpenStudio\CmsBundle\Sitemap\SitemapCache;
use OpenStudio\CmsBundle\Tests\Support\InMemoryMenuRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageRows;
use OpenStudio\CmsBundle\Tests\Support\InMemorySettingStore;
use OpenStudio\CmsBundle\Tests\Support\RecordingCachePurger;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * How far a change of a page reaches, in the core: the page itself and what is under it in the shared cache, the
 * lists of pages and the sitemap, the menus only when one of them links to a page that changed.
 */
final class PageInvalidatorTest extends TestCase
{
    private TagAwareAdapter $cache;

    private RecordingCachePurger $purged;

    private InMemoryPageRows $pages;

    private InMemoryMenuRows $menus;

    private PageInvalidator $invalidator;

    protected function setUp(): void
    {
        $this->cache = new TagAwareAdapter(new ArrayAdapter());
        $this->purged = new RecordingCachePurger();
        $this->pages = new InMemoryPageRows();
        $this->menus = new InMemoryMenuRows();
        $settings = new InMemorySettingStore();
        $http = new CachePurger([$this->purged], new NullLogger());
        $this->invalidator = new PageInvalidator(
            new MenuCache($settings, $this->cache),
            new PartialCache($this->cache, $http),
            $http,
            $this->menus,
            new PageDescendants($this->pages),
            new SitemapCache($settings, $this->cache),
            new ScheduledChanges($this->cache, $this->pages),
        );
    }

    public function testAChangeOfContentDropsThePagesAndTheListsAndTheSitemapButNotTheMenus(): void
    {
        $this->keep('thelia_cms_sitemap', 'sitemap');
        $this->keep('thelia_cms_menu', 'menu');
        $this->keep(PartialFragmentRenderer::tagFor(PageListPartial::NAME), 'list');

        $this->invalidator->contentChanged(4, 4, 7);

        self::assertFalse($this->cache->hasItem('sitemap'), 'The sitemap is a list of pages.');
        self::assertFalse($this->cache->hasItem('list'), 'The lists of pages show the change.');
        self::assertTrue($this->cache->hasItem('menu'), 'No page changed what a link shows.');
        self::assertSame([CacheTags::page(4), CacheTags::page(7), CacheTags::partial(PageListPartial::NAME)], $this->sorted($this->purged->purged));
    }

    public function testAChangeOfPresenceReachesWhatIsUnderThePageAtAnyDepthTheBinIncluded(): void
    {
        $root = $this->pages->create(new NewPage());
        $child = $this->pages->create(new NewPage(parent: $root));
        $grandchild = $this->pages->create(new NewPage(parent: $child));
        $other = $this->pages->create(new NewPage());

        $this->invalidator->presenceChanged($root);

        self::assertContains(CacheTags::page($root), $this->purged->purged);
        self::assertContains(CacheTags::page($child), $this->purged->purged);
        self::assertContains(CacheTags::page($grandchild), $this->purged->purged);
        self::assertNotContains(CacheTags::page($other), $this->purged->purged);
    }

    public function testAPageInTheBinUnderTheChangedPageIsReachedToo(): void
    {
        $root = $this->pages->create(new NewPage());
        $binned = $this->pages->create(new NewPage(parent: $root));
        $this->pages->moveToBin([$binned], null);

        $this->invalidator->presenceChanged($root);

        self::assertContains(CacheTags::page($binned), $this->purged->purged, 'The bin is shown as long as it is kept: a page restored from it must not show an old title.');
    }

    public function testTheNextScheduledChangeIsReadAgainAfterAWrite(): void
    {
        $scheduled = new ScheduledChanges($this->cache, $this->pages);
        $now = new \DateTimeImmutable('2026-11-27 10:00:00');
        self::assertNull($scheduled->next($now));
        $this->pages->create(new NewPage(publishAt: $now->modify('+1 hour')));
        self::assertNull($scheduled->next($now), 'The answer is kept until a write says so.');

        $this->invalidator->listsChanged();

        self::assertNotNull($scheduled->next($now), 'The write dropped it.');
    }

    public function testTheMenusAreDroppedOnlyWhenOneLinksToAPageThatChanged(): void
    {
        $linked = $this->pages->create(new NewPage());
        $unlinked = $this->pages->create(new NewPage());
        $menu = $this->menus->addMenu('footer', 'fr_FR', true);
        $this->menus->addEntry($menu, new MenuEntryValues(parent: 0, position: 1, targetType: MenuTargetType::Page->value, targetId: $linked));
        $this->keep('thelia_cms_menu', 'menu');

        $this->invalidator->presenceChanged($unlinked);

        self::assertTrue($this->cache->hasItem('menu'), 'No menu links to this page.');
        self::assertNotContains(CacheTags::MENUS, $this->purged->purged);

        $this->invalidator->presenceChanged($linked);

        self::assertFalse($this->cache->hasItem('menu'));
        self::assertContains(CacheTags::MENUS, $this->purged->purged);
    }

    public function testAChangeOfPresenceOfALinkedDescendantDropsTheMenusToo(): void
    {
        $root = $this->pages->create(new NewPage());
        $child = $this->pages->create(new NewPage(parent: $root));
        $menu = $this->menus->addMenu('footer', 'fr_FR', true);
        $this->menus->addEntry($menu, new MenuEntryValues(parent: 0, position: 1, targetType: MenuTargetType::Page->value, targetId: $child));

        $this->invalidator->presenceChanged($root);

        self::assertNotContains(CacheTags::MENUS, $this->purged->purged, 'The menu links to the child: only the pages named are asked about, as before.');
    }

    public function testTheListsAloneAreDroppedWithoutNamingAPage(): void
    {
        $this->keep('thelia_cms_sitemap', 'sitemap');

        $this->invalidator->listsChanged();

        self::assertFalse($this->cache->hasItem('sitemap'));
        self::assertSame([CacheTags::partial(PageListPartial::NAME)], $this->purged->purged);
    }

    private function keep(string $tag, string $key): void
    {
        $item = $this->cache->getItem($key);
        $item->set('kept')->tag($tag);
        $this->cache->save($item);
        self::assertTrue($this->cache->hasItem($key));
    }

    /**
     * @param list<string> $tags
     *
     * @return list<string>
     */
    private function sorted(array $tags): array
    {
        $tags = array_values(array_unique($tags));
        sort($tags);

        return $tags;
    }
}

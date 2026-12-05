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

namespace OpenStudio\CmsBundle\Tests\Unit\Http;

use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\Http\PageCacheListener;
use OpenStudio\CmsBundle\Http\PageCachePolicy;
use OpenStudio\CmsBundle\Http\SharedPageCache;
use OpenStudio\CmsBundle\Page\ScheduledChanges;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageRows;
use OpenStudio\CmsBundle\Tests\Support\InMemorySettingStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Who has the last word on the cache headers of a page: the shared cache of
 * the host once it is on, the module when the host has none or has it off.
 */
final class PageCacheListenerTest extends TestCase
{
    public function testWithoutASharedCacheThePageOfTheModuleIsGivenItsOwnHeaders(): void
    {
        $response = $this->answer(null, CacheTags::forPage(7));

        self::assertSame(implode(',', CacheTags::forPage(7)), $response->headers->get('Cache-Tag'));
        self::assertTrue($response->headers->hasCacheControlDirective('s-maxage'));
        self::assertTrue($response->headers->hasCacheControlDirective('public'));
    }

    public function testWithoutASharedCacheAPageOfTheShopIsLeftAsItIs(): void
    {
        $response = $this->answer(null, []);

        self::assertFalse($response->headers->has('Cache-Tag'));
        self::assertFalse($response->headers->hasCacheControlDirective('s-maxage'));
    }

    public function testASharedCacheThatIsOffLeavesTheHeadersToTheModuleAndIsToldNothing(): void
    {
        $cache = new RecordingSharedPageCache(active: false);

        $response = $this->answer($cache, CacheTags::forPage(7));

        self::assertSame([], $cache->tagged);
        self::assertSame(implode(',', CacheTags::forPage(7)), $response->headers->get('Cache-Tag'));
        self::assertTrue($response->headers->hasCacheControlDirective('s-maxage'));
    }

    public function testASharedCacheThatIsOnIsToldWhatThePageShowsAndWritesNoHeaderOfTheModule(): void
    {
        $cache = new RecordingSharedPageCache(active: true);

        $response = $this->answer($cache, CacheTags::forPage(7), [...CacheTags::forPage(9), ...CacheTags::forPage(7)]);

        self::assertSame([[CacheTags::SITE, CacheTags::MENUS, CacheTags::page(7), CacheTags::page(9)]], $cache->tagged);
        self::assertFalse($response->headers->has('Cache-Tag'));
        self::assertFalse($response->headers->hasCacheControlDirective('s-maxage'));
    }

    public function testASharedCacheThatIsOnTagsEveryPageUnderTheSiteAndTheMenusEvenOneOfTheShop(): void
    {
        $cache = new RecordingSharedPageCache(active: true);

        $this->answer($cache, []);

        self::assertSame([[CacheTags::SITE, CacheTags::MENUS]], $cache->tagged);
    }

    /**
     * @param list<string> $tags
     * @param list<string> $shown
     */
    private function answer(?SharedPageCache $shared, array $tags, array $shown = []): Response
    {
        $store = new InMemorySettingStore([PageCachePolicy::TTL_SETTING => '600']);
        $listener = new PageCacheListener(
            new PageCachePolicy($store, new ScheduledChanges(new TagAwareAdapter(new ArrayAdapter()), new InMemoryPageRows())),
            new CmsSettings($store),
            $shared,
        );
        $request = Request::create('/a-page');

        if ([] !== $tags) {
            $request->attributes->set(PageCacheListener::TAGS_ATTRIBUTE, $tags);
        }

        if ([] !== $shown) {
            $request->attributes->set(PageCacheListener::SHOWN_TAGS_ATTRIBUTE, $shown);
        }

        $response = new Response();
        $listener->onKernelResponse(new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response));

        return $response;
    }
}

final class RecordingSharedPageCache implements SharedPageCache
{
    /** @var list<list<string>> */
    public array $tagged = [];

    public function __construct(private readonly bool $active)
    {
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function tag(array $tags): void
    {
        $this->tagged[] = $tags;
    }
}

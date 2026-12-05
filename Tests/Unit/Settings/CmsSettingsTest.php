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

namespace OpenStudio\CmsBundle\Tests\Unit\Settings;

use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SiteMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use OpenStudio\CmsBundle\Tests\Support\InMemorySettingStore;

/**
 * The settings of the site read as values: what a setting never saved, saved
 * empty or saved out of range reads, whatever the host stores.
 */
final class CmsSettingsTest extends TestCase
{
    public function testTheModeOfASiteNobodyConfiguredIsTheOneTheHostSays(): void
    {
        $store = new InMemorySettingStore();
        $onAHostWithNoShop = new CmsSettings($store, SiteMode::Showcase);

        self::assertSame(SiteMode::Showcase, $onAHostWithNoShop->siteMode());
        self::assertTrue($onAHostWithNoShop->isShowcase());
        self::assertSame(SiteMode::Commerce, (new CmsSettings($store))->siteMode(), 'A shop is the default.');

        $store->set(CmsSettings::SITE_MODE, 'commerce');
        self::assertFalse($onAHostWithNoShop->isShowcase(), 'What is stored wins over the default of the host.');

        $store->set(CmsSettings::SITE_MODE, 'vitrine');
        self::assertTrue((new CmsSettings($store))->isShowcase());

        $store->set(CmsSettings::SITE_MODE, 'nonsense');
        self::assertTrue($onAHostWithNoShop->isShowcase(), 'A value nobody can read is nothing stored.');
    }

    public function testNothingSavedReadsTheDefaults(): void
    {
        $settings = new CmsSettings(new InMemorySettingStore());

        self::assertSame(SiteMode::Commerce, $settings->siteMode());
        self::assertNull($settings->homePageId());
        self::assertNull($settings->notFoundPageId());
        self::assertNull($settings->maintenancePageId());
        self::assertSame(30, $settings->trashRetentionDays());
        self::assertSame(0, $settings->httpCacheTtl());
        self::assertFalse($settings->headingCheckBlocks());
        self::assertFalse($settings->accessibilityCheckBlocks());
        self::assertFalse($settings->isMaintenanceActive());
        self::assertSame([], $settings->maintenanceAllowlist());
    }

    /**
     * @return iterable<string, array{string, ?int}>
     */
    public static function pageIds(): iterable
    {
        yield 'a page' => ['12', 12];
        yield 'saved empty' => ['', null];
        yield 'zero' => ['0', null];
        yield 'below zero' => ['-4', null];
    }

    #[DataProvider('pageIds')]
    public function testAPageIdReadsAPageOrNone(string $stored, ?int $read): void
    {
        $settings = new CmsSettings(new InMemorySettingStore([
            CmsSettings::HOME_PAGE => $stored,
            CmsSettings::NOT_FOUND_PAGE => $stored,
            CmsSettings::MAINTENANCE_PAGE => $stored,
        ]));

        self::assertSame($read, $settings->homePageId());
        self::assertSame($read, $settings->notFoundPageId());
        self::assertSame($read, $settings->maintenancePageId());
    }

    public function testTheHomePageIsSavedAndClearedThroughTheStore(): void
    {
        $store = new InMemorySettingStore();
        $settings = new CmsSettings($store);

        $settings->saveHomePageId(7);
        self::assertSame(7, $settings->homePageId());

        $settings->saveHomePageId(null);
        self::assertSame('', $store->get(CmsSettings::HOME_PAGE), 'Saved empty, as Thelia stored it.');
        self::assertNull($settings->homePageId());
    }

    /**
     * @return iterable<string, array{?string, int}>
     */
    public static function trashDays(): iterable
    {
        yield 'never saved' => [null, 30];
        yield 'saved empty' => ['', 30];
        yield 'blank' => ['  ', 30];
        yield 'zero keeps them' => ['0', 0];
        yield 'ten' => ['10', 10];
        yield 'over ten years' => ['99999', 3650];
    }

    #[DataProvider('trashDays')]
    public function testTheTrashRetentionReadsItsDefaultAndItsCap(?string $stored, int $days): void
    {
        $store = new InMemorySettingStore(null === $stored ? [] : [CmsSettings::TRASH_RETENTION_DAYS => $stored]);

        self::assertSame($days, (new CmsSettings($store))->trashRetentionDays());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function cacheTtls(): iterable
    {
        yield 'in range' => ['600', 600];
        yield 'saved empty' => ['', 0];
        yield 'below zero' => ['-5', 0];
        yield 'over a day' => ['100000', CmsSettings::MAX_HTTP_CACHE_TTL];
    }

    #[DataProvider('cacheTtls')]
    public function testTheHttpCacheTtlIsBoundedOnRead(string $stored, int $ttl): void
    {
        self::assertSame($ttl, (new CmsSettings(new InMemorySettingStore([CmsSettings::HTTP_CACHE_TTL => $stored])))->httpCacheTtl());
    }

    public function testOnlyBlockBlocksAndOnlyOneTurnsMaintenanceOn(): void
    {
        $settings = new CmsSettings(new InMemorySettingStore([
            CmsSettings::HEADING_CHECK_MODE => 'block',
            CmsSettings::ACCESSIBILITY_CHECK_MODE => 'Block',
            CmsSettings::MAINTENANCE_ACTIVE => 'yes',
        ]));

        self::assertTrue($settings->headingCheckBlocks());
        self::assertFalse($settings->accessibilityCheckBlocks(), 'Only `block`, as written.');
        self::assertFalse($settings->isMaintenanceActive(), 'Only `1`.');
    }

    public function testTheAllowlistIsSplitOnSpacesCommasAndSemicolons(): void
    {
        $settings = new CmsSettings(new InMemorySettingStore([CmsSettings::MAINTENANCE_ALLOWLIST => "203.0.113.4, 198.51.100.0/24;\n2001:db8::1  "]));

        self::assertSame(['203.0.113.4', '198.51.100.0/24', '2001:db8::1'], $settings->maintenanceAllowlist());
    }

    public function testSavingWritesStringsTheReadsGiveBack(): void
    {
        $store = new InMemorySettingStore();
        $settings = new CmsSettings($store);

        $settings->save(SiteMode::Showcase, 4, true, ' 203.0.113.4 ', null, 99999, 100000);

        self::assertSame(SiteMode::Showcase, $settings->siteMode());
        self::assertSame(4, $settings->notFoundPageId());
        self::assertTrue($settings->isMaintenanceActive());
        self::assertSame(['203.0.113.4'], $settings->maintenanceAllowlist());
        self::assertSame('', $store->get(CmsSettings::MAINTENANCE_PAGE));
        self::assertSame(3650, $settings->trashRetentionDays());
        self::assertSame(CmsSettings::MAX_HTTP_CACHE_TTL, $settings->httpCacheTtl());
    }

    public function testSavingWithNoModeLeavesTheModeAloneEvenIfNeverStored(): void
    {
        $store = new InMemorySettingStore();
        $settings = new CmsSettings($store, SiteMode::Showcase);

        $settings->save(null, null, false, '', null, null, null);

        self::assertNull($store->get(CmsSettings::SITE_MODE));
        self::assertSame(SiteMode::Showcase, $settings->siteMode(), 'The default of the host still speaks.');

        $store->set(CmsSettings::SITE_MODE, SiteMode::Commerce->value);
        $settings->save(null, null, false, '', null, null, null);

        self::assertSame(SiteMode::Commerce, $settings->siteMode());
    }
}

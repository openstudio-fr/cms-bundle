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

namespace OpenStudio\CmsBundle\Tests\Unit\ImportExport;

use OpenStudio\CmsBundle\ImportExport\ExportFormat;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\Step\SettingsStep;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SiteMode;
use OpenStudio\CmsBundle\Tests\Support\InMemorySettingStore;
use OpenStudio\CmsBundle\Tests\Support\InMemorySiteModeHost;
use PHPUnit\Framework\TestCase;

/**
 * The settings of a file applied to a host, its site mode played by the double of the port.
 */
final class SettingsStepTest extends TestCase
{
    public function testTheModeOfTheFileIsSavedAndWhatTheHostSaysIsInTheReport(): void
    {
        $store = new InMemorySettingStore();
        $host = new InMemorySiteModeHost(offers: true, notice: 'A profile was made.');

        $report = $this->import($store, $host);

        self::assertSame(SiteMode::Showcase, (new CmsSettings($store))->siteMode());
        self::assertSame([SiteMode::Showcase], $host->followed);
        self::assertSame(['A profile was made.'], $report->warnings());
        self::assertSame(12, (new CmsSettings($store))->homePageId(), 'The home page is the one just imported.');
    }

    public function testAHostThatOffersNoModeKeepsItsOwnAndTakesTheRest(): void
    {
        $store = new InMemorySettingStore();
        $host = new InMemorySiteModeHost(offers: false);

        $report = $this->import($store, $host);

        self::assertNull($store->get(CmsSettings::SITE_MODE));
        self::assertSame([], $host->followed);
        self::assertSame([], $report->warnings());
        self::assertSame(45, (new CmsSettings($store))->trashRetentionDays());
    }

    private function import(InMemorySettingStore $store, InMemorySiteModeHost $host): ImportReport
    {
        $report = new ImportReport();

        (new SettingsStep(new CmsSettings($store), $host))->import(SiteDocument::fromArray([
            'format' => ExportFormat::NAME,
            'version' => ExportFormat::VERSION,
            'locales' => ['fr_FR'],
            'settings' => ['site_mode' => 'vitrine', 'home_page' => 'page-1', 'trash_retention_days' => 45],
        ]), $report, ['page-1' => 12]);

        return $report;
    }
}

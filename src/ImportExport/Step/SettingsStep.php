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

namespace OpenStudio\CmsBundle\ImportExport\Step;

use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\Settings\Admin\SiteModeHost;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SiteMode;

/**
 * The settings of a file, the pages they name being the ones just imported.
 */
final readonly class SettingsStep
{
    public function __construct(
        private CmsSettings $settings,
        private SiteModeHost $siteModeHost,
    ) {
    }

    /**
     * @param array<string, int> $pageIds
     */
    public function import(SiteDocument $document, ImportReport $report, array $pageIds): void
    {
        $settings = $document->settings();

        if ([] === $settings) {
            return;
        }

        $page = static fn (?string $uid): ?int => null !== $uid ? ($pageIds[$uid] ?? null) : null;

        $homePageId = $page($settings['home_page'] ?? null);

        // A host that offers no mode keeps its own, as its settings screen does.
        $mode = $this->siteModeHost->offersSiteMode() ? SiteMode::fromStorage($settings['site_mode'] ?? null) : null;

        $this->settings->save(
            $mode,
            $page($settings['404_page'] ?? null),
            $this->settings->isMaintenanceActive(),
            implode("\n", $this->settings->maintenanceAllowlist()),
            $page($settings['maintenance_page'] ?? null),
            (int) ($settings['trash_retention_days'] ?? 30),
            (int) ($settings['http_cache_ttl'] ?? 0),
        );

        $notice = null === $mode ? null : $this->siteModeHost->followed($mode);
        $this->settings->saveHomePageId($homePageId);

        if (null !== $notice) {
            $report->warn($notice);
        }

        $report->created('settings');
    }
}

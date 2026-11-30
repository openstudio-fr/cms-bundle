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

namespace OpenStudio\CmsBundle\Settings\Admin;

use OpenStudio\CmsBundle\Generation\GeneratorSettings;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicyMode;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicySettings;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SiteMode;

/**
 * What saving the settings screen does, whatever the host: the settings of the site, the policy of content security,
 * the generator when the host has one, what follows a site mode when the host offers one, the purge of the shared
 * cache and the entry of the activity log. A host that offers no mode, or has no generator, never has those saved.
 */
final readonly class CmsSettingsWriter
{
    public function __construct(
        private CmsSettings $settings,
        private ContentSecurityPolicySettings $contentSecurityPolicy,
        private GeneratorSettings $generator,
        private SiteModeHost $siteMode,
        private GeneratorSettingsHost $generatorHost,
        private CachePurger $httpCache,
        private ActivityLog $activityLog,
    ) {
    }

    /**
     * @param array<string, mixed> $data the values of the form of the screen
     *
     * @return string|null a notice the host asks to show (untranslated), or null
     */
    public function save(array $data): ?string
    {
        $mode = $this->siteMode->offersSiteMode() ? SiteMode::fromStorage($data['siteMode']) : null;

        $this->settings->save(
            mode: $mode,
            notFoundPageId: null === $data['notFoundPageId'] ? null : (int) $data['notFoundPageId'],
            maintenanceActive: (bool) $data['maintenanceActive'],
            maintenanceAllowlist: (string) $data['maintenanceAllowlist'],
            maintenancePageId: null === $data['maintenancePageId'] ? null : (int) $data['maintenancePageId'],
            // Left empty means "the default"; a typed 0 means "keep them".
            trashRetentionDays: null === $data['trashRetentionDays'] ? null : (int) $data['trashRetentionDays'],
            httpCacheTtl: null === $data['httpCacheTtl'] ? null : (int) $data['httpCacheTtl'],
        );

        $notice = null === $mode ? null : $this->siteMode->followed($mode);

        $this->contentSecurityPolicy->save(ContentSecurityPolicyMode::fromStorage($data['cspMode']), (string) $data['cspHosts']);

        if ($this->generatorHost->hasGenerator()) {
            $this->generator->save(
                maxTokens: (int) $data['generatorMaxTokens'],
                webFetch: (bool) $data['generatorWebFetch'],
                componentMaking: (bool) $data['generatorComponentMaking'],
            );
            $this->generator->saveAiLabel((bool) $data['aiLabel']);
            $this->generator->saveText(maxTokens: (int) $data['textMaxTokens']);
        }

        // These settings show on every page, so every cached page is stale.
        $this->httpCache->purge([CacheTags::SITE]);

        $this->activityLog->record('UPDATE', 0, \sprintf(
            'CMS settings saved (mode %s, maintenance %s)',
            ($mode ?? $this->settings->siteMode())->value,
            $data['maintenanceActive'] ? 'on' : 'off',
        ), CmsResources::SETTINGS);

        return $notice;
    }
}

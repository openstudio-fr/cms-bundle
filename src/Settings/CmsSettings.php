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

namespace OpenStudio\CmsBundle\Settings;

use OpenStudio\CmsBundle\Page\TrashRetention;
use Symfony\Bundle\FrameworkBundle\Routing\Attribute\AsRoutingConditionService;

/**
 * The settings of the module, read as values rather than as strings.
 *
 * They live in the store of the host (SettingStore), scoped to the product.
 * Everything that reads them goes through here: a listener asking
 * `'1' === $store->get(...)` in its own way is how a flag ends up meaning two
 * different things in two places.
 *
 * Routes read them too, through `service('theliacms_settings')` in their
 * condition: a route that only exists on a showcase site is one the router
 * skips on a shop, so the next route claiming the path answers instead.
 */
#[AsRoutingConditionService(alias: CmsSettings::ROUTING_ALIAS)]
final readonly class CmsSettings
{
    /** Name routes call these settings by in their condition. */
    public const string ROUTING_ALIAS = 'theliacms_settings';

    public const string SITE_MODE = 'site_mode';

    public const string HOME_PAGE = 'home_page_id';
    public const string NOT_FOUND_PAGE = '404_page_id';
    public const string MAINTENANCE_ACTIVE = 'maintenance_active';
    public const string MAINTENANCE_ALLOWLIST = 'maintenance_allowlist';
    public const string MAINTENANCE_PAGE = 'maintenance_page_id';
    public const string TRASH_RETENTION_DAYS = 'trash_retention_days';
    public const string HTTP_CACHE_TTL = 'http_cache_ttl';

    /** Off by default: a site puts a proxy in front of itself on purpose. */
    public const int DEFAULT_HTTP_CACHE_TTL = 0;

    /** A day. Past that the tags matter more than the age. */
    public const int MAX_HTTP_CACHE_TTL = 86400;

    public const string HEADING_CHECK_MODE = 'heading_check_mode';
    public const string ACCESSIBILITY_CHECK_MODE = 'accessibility_check_mode';

    /**
     * How long a client is asked to wait before coming back. Long enough for a
     * deployment, short enough that a crawler comes back the same day — and it
     * is what keeps a maintenance page from being indexed in place of the site.
     */
    public const int RETRY_AFTER = 3600;

    public function __construct(
        private SettingStore $store,
        // What a site nobody configured is: a shop on Thelia, a showcase on a host with no shop.
        private SiteMode $defaultSiteMode = SiteMode::Commerce,
    ) {
    }

    public function siteMode(): SiteMode
    {
        return SiteMode::fromStorage($this->store->get(self::SITE_MODE), $this->defaultSiteMode);
    }

    public function isShowcase(): bool
    {
        return $this->siteMode()->isShowcase();
    }

    /** The page served at the root of the site. */
    public function homePageId(): ?int
    {
        return $this->pageId(self::HOME_PAGE);
    }

    public function saveHomePageId(?int $pageId): void
    {
        $this->store->set(self::HOME_PAGE, (string) ($pageId ?? ''));
    }

    public function notFoundPageId(): ?int
    {
        return $this->pageId(self::NOT_FOUND_PAGE);
    }

    public function maintenancePageId(): ?int
    {
        return $this->pageId(self::MAINTENANCE_PAGE);
    }

    /**
     * How many days a deleted page waits in the bin before it goes for good.
     * Zero means it waits until somebody deletes it by hand.
     */
    public function trashRetentionDays(): int
    {
        $raw = $this->store->get(self::TRASH_RETENTION_DAYS);

        // Never configured is not the same as configured to zero: an unset
        // setting takes the default, a zero says "keep them".
        if (null === $raw || '' === trim($raw)) {
            return TrashRetention::DEFAULT_DAYS;
        }

        return TrashRetention::normalize((int) $raw);
    }

    /** Seconds a shared cache may keep a page. Zero means it may not. */
    public function httpCacheTtl(): int
    {
        return max(0, min(
            (int) ($this->store->get(self::HTTP_CACHE_TTL) ?? self::DEFAULT_HTTP_CACHE_TTL),
            self::MAX_HTTP_CACHE_TTL,
        ));
    }

    /**
     * Whether a page whose heading structure is broken is kept offline, rather
     * than published with a warning to its author.
     */
    public function headingCheckBlocks(): bool
    {
        return 'block' === $this->store->get(self::HEADING_CHECK_MODE);
    }

    /**
     * Whether a page with an undescribed image or a link that says nothing is
     * kept offline, rather than published with a warning to its author. Its
     * own setting: a site that keeps broken headings offline did not ask for
     * this one.
     */
    public function accessibilityCheckBlocks(): bool
    {
        return 'block' === $this->store->get(self::ACCESSIBILITY_CHECK_MODE);
    }

    public function isMaintenanceActive(): bool
    {
        return '1' === $this->store->get(self::MAINTENANCE_ACTIVE);
    }

    /**
     * Addresses that reach the site while it is under maintenance: single IPs,
     * v4 or v6, and CIDR ranges.
     *
     * @return list<string>
     */
    public function maintenanceAllowlist(): array
    {
        $raw = $this->store->get(self::MAINTENANCE_ALLOWLIST) ?? '';

        // Typed by a human in a textarea: one per line, or separated by commas,
        // or both.
        $entries = preg_split('/[\s,;]+/', $raw) ?: [];

        return array_values(array_filter(array_map('trim', $entries), static fn (string $entry): bool => '' !== $entry));
    }

    /**
     * A Thelia shop also turns its prices off or on with the mode
     * (ShowcasePriceDisplay): its adapter does it after this save. A null mode leaves the mode alone.
     */
    public function save(
        ?SiteMode $mode,
        ?int $notFoundPageId,
        bool $maintenanceActive,
        string $maintenanceAllowlist,
        ?int $maintenancePageId,
        ?int $trashRetentionDays,
        ?int $httpCacheTtl,
    ): void {
        // A host that offers no mode passes none: what the store holds, or its default, stays as it is.
        if (null !== $mode) {
            $this->store->set(self::SITE_MODE, $mode->value);
        }

        $this->store->set(self::NOT_FOUND_PAGE, (string) ($notFoundPageId ?? ''));
        $this->store->set(self::MAINTENANCE_ACTIVE, $maintenanceActive ? '1' : '0');
        $this->store->set(self::MAINTENANCE_ALLOWLIST, trim($maintenanceAllowlist));
        $this->store->set(self::MAINTENANCE_PAGE, (string) ($maintenancePageId ?? ''));
        $this->store->set(self::TRASH_RETENTION_DAYS, (string) TrashRetention::normalize($trashRetentionDays));
        $this->store->set(self::HTTP_CACHE_TTL, (string) max(0, min((int) $httpCacheTtl, self::MAX_HTTP_CACHE_TTL)));
    }

    private function pageId(string $key): ?int
    {
        $id = (int) $this->store->get($key);

        return $id > 0 ? $id : null;
    }
}

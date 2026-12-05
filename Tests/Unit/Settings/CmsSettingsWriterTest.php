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

use OpenStudio\CmsBundle\Consent\ConsentSettings;
use OpenStudio\CmsBundle\Generation\GeneratorSettings;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicyMode;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicySettings;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\Admin\CmsSettingsWriter;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SiteMode;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OpenStudio\CmsBundle\Tests\Support\InMemoryActivityLog;
use OpenStudio\CmsBundle\Tests\Support\InMemoryGeneratorSettingsHost;
use OpenStudio\CmsBundle\Tests\Support\InMemorySettingStore;
use OpenStudio\CmsBundle\Tests\Support\InMemorySiteModeHost;
use OpenStudio\CmsBundle\Tests\Support\RecordingCachePurger;

/**
 * What saving the settings screen does, with the two ports of the host played by their doubles: what follows a mode,
 * what a host that offers no mode or has no generator never saves, the purge and the log.
 */
final class CmsSettingsWriterTest extends TestCase
{
    private InMemorySettingStore $store;

    private RecordingCachePurger $purger;

    private InMemoryActivityLog $log;

    protected function setUp(): void
    {
        $this->store = new InMemorySettingStore();
        $this->purger = new RecordingCachePurger();
        $this->log = new InMemoryActivityLog();
    }

    public function testAHostThatOffersTheModeSavesItAndLetsItsEffectsFollow(): void
    {
        $host = new InMemorySiteModeHost(offers: true, notice: 'A profile was made.');

        $notice = $this->writer($host)->save($this->data(['siteMode' => 'vitrine']));

        self::assertSame(SiteMode::Showcase, $this->settings()->siteMode());
        self::assertSame([SiteMode::Showcase], $host->followed);
        self::assertSame('A profile was made.', $notice);
    }

    public function testAHostThatOffersNoModeSavesNoneAndNothingFollows(): void
    {
        $host = new InMemorySiteModeHost(offers: false);

        $notice = $this->writer($host)->save($this->data(['siteMode' => 'commerce']));

        self::assertNull($this->store->get(CmsSettings::SITE_MODE), 'The value posted is not written, nor the default of the host.');
        self::assertSame([], $host->followed);
        self::assertNull($notice);
        self::assertSame('0', $this->store->get(CmsSettings::MAINTENANCE_ACTIVE), 'The rest is saved.');
    }

    public function testAHostWithoutAGeneratorSavesNoneOfItsSettings(): void
    {
        $this->writer(new InMemorySiteModeHost(), new InMemoryGeneratorSettingsHost(has: false))->save($this->data(['generatorMaxTokens' => 5000, 'aiLabel' => true]));

        self::assertNull($this->store->get(GeneratorSettings::MAX_TOKENS));
        self::assertNull($this->store->get(GeneratorSettings::AI_LABEL));
        self::assertNull($this->store->get(GeneratorSettings::TEXT_MAX_TOKENS));
    }

    public function testAHostWithAGeneratorHasItsSettingsSaved(): void
    {
        $this->writer(new InMemorySiteModeHost(), new InMemoryGeneratorSettingsHost(has: true))->save($this->data(['generatorMaxTokens' => 5000, 'generatorWebFetch' => true, 'generatorComponentMaking' => true, 'aiLabel' => true, 'textMaxTokens' => 3000]));

        $generator = new GeneratorSettings($this->store);
        self::assertSame(5000, $generator->maxTokens());
        self::assertTrue($generator->webFetch());
        self::assertTrue($generator->componentMaking());
        self::assertTrue($generator->showsAiLabel());
        self::assertSame(3000, $generator->textMaxTokens());
    }

    public function testEverySettingOfTheScreenIsSavedUnderItsOwnName(): void
    {
        $this->writer(new InMemorySiteModeHost())->save($this->data([
            'notFoundPageId' => 11,
            'maintenanceActive' => true,
            'maintenancePageId' => 22,
            'maintenanceAllowlist' => " 203.0.113.9 \n2001:db8::1",
            'trashRetentionDays' => 45,
            'httpCacheTtl' => 900,
        ]));

        $settings = $this->settings();
        self::assertSame(11, $settings->notFoundPageId());
        self::assertTrue($settings->isMaintenanceActive());
        self::assertSame(22, $settings->maintenancePageId());
        self::assertSame(['203.0.113.9', '2001:db8::1'], $settings->maintenanceAllowlist());
        self::assertSame(45, $settings->trashRetentionDays());
        self::assertSame(900, $settings->httpCacheTtl());
    }

    public function testTheSharedCacheIsPurgedForTheWholeSite(): void
    {
        $this->writer(new InMemorySiteModeHost())->save($this->data([]));

        self::assertSame([CacheTags::SITE], $this->purger->purged);
    }

    public function testTheSaveIsLoggedUnderTheRightOfTheSettingsWithTheModeTheSiteHas(): void
    {
        $this->store->set(CmsSettings::SITE_MODE, SiteMode::Commerce->value);

        $this->writer(new InMemorySiteModeHost(offers: false))->save($this->data(['maintenanceActive' => true]));

        self::assertCount(1, $this->log->entries);
        self::assertSame('UPDATE', $this->log->entries[0]['action']);
        self::assertSame(CmsResources::SETTINGS, $this->log->entries[0]['resource']);
        self::assertSame('CMS settings saved (mode commerce, maintenance on)', $this->log->entries[0]['message']);
    }

    public function testThePolicyOfContentSecurityIsSaved(): void
    {
        $this->writer(new InMemorySiteModeHost())->save($this->data(['cspMode' => 'enforce', 'cspHosts' => "https://a.example\nhttps://b.example"]));

        $policy = new ContentSecurityPolicySettings($this->store, new ConsentSettings($this->store));
        self::assertSame(ContentSecurityPolicyMode::Enforce, $policy->mode());
        self::assertSame(['https://a.example', 'https://b.example'], $policy->hosts());
    }

    private function writer(InMemorySiteModeHost $siteMode, ?InMemoryGeneratorSettingsHost $generator = null): CmsSettingsWriter
    {
        return new CmsSettingsWriter(
            $this->settings(),
            new ContentSecurityPolicySettings($this->store, new ConsentSettings($this->store)),
            new GeneratorSettings($this->store),
            $siteMode,
            $generator ?? new InMemoryGeneratorSettingsHost(has: false),
            new CachePurger([$this->purger], new NullLogger()),
            $this->log,
        );
    }

    private function settings(): CmsSettings
    {
        return new CmsSettings($this->store);
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function data(array $values): array
    {
        return $values + [
            'siteMode' => 'commerce',
            'notFoundPageId' => null,
            'maintenanceActive' => false,
            'maintenancePageId' => null,
            'maintenanceAllowlist' => '',
            'trashRetentionDays' => null,
            'httpCacheTtl' => null,
            'cspMode' => 'off',
            'cspHosts' => '',
            'generatorMaxTokens' => 48000,
            'generatorWebFetch' => false,
            'generatorComponentMaking' => false,
            'aiLabel' => false,
            'textMaxTokens' => 2000,
        ];
    }
}

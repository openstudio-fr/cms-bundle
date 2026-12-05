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

namespace App\Tests\Settings;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Settings\DbalSettingStore;
use OpenStudio\CmsBundle\Symfony\Settings\SiteConfiguration;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use OpenStudio\CmsBundle\Tests\Contract\Settings\SettingStoreContract;

/**
 * The store of the settings in a Symfony application: the table
 * `cms_setting`, and the six settings no screen writes, from the
 * configuration of the application.
 */
final class DbalSettingStoreTest extends KernelTestCase
{
    use SettingStoreContract;

    protected function setUp(): void
    {
        self::bootKernel();

        $request = Request::create('/');
        $request->setLocale('en');
        $this->requests()->push($request);
    }

    public function testTheSchemaOfTheApplicationHoldsTheTable(): void
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $schema = (new SchemaTool($entityManager))->getSchemaFromMetadata([]);

        self::assertTrue($schema->hasTable(DbalSettingStore::TABLE), 'doctrine:schema:update and the migrations see it.');
    }

    public function testTheSettingsNoScreenWritesComeFromTheConfiguration(): void
    {
        // The demonstration host sets two of them (src/Kernel.php), and leaves the others to their defaults.
        self::assertSame('block', $this->store()->get(SiteConfiguration::HEADING_CHECK_MODE));
        self::assertSame('900', $this->store()->get(SiteConfiguration::CACHE_TTL));
        self::assertSame('warn', $this->store()->get(SiteConfiguration::ACCESSIBILITY_CHECK_MODE));
        self::assertSame('0', $this->store()->get(SiteConfiguration::FOOTER_MENU_HOOK));
        self::assertSame('1', $this->store()->get(SiteConfiguration::ITEM_CONTENT_HOOK));
        self::assertSame('', $this->store()->get(SiteConfiguration::SITE_TYPOGRAPHY));
    }

    public function testASettingOfTheConfigurationIsNotWritten(): void
    {
        $this->expectException(\LogicException::class);

        $this->store()->set(SiteConfiguration::HEADING_CHECK_MODE, 'warn');
    }

    public function testASettingOfTheConfigurationIsNotDeleted(): void
    {
        $this->expectException(\LogicException::class);

        $this->store()->delete(SiteConfiguration::CACHE_TTL);
    }

    protected function store(): SettingStore
    {
        $store = self::getContainer()->get('test.'.SettingStore::class);
        self::assertInstanceOf(SettingStore::class, $store);

        return $store;
    }

    protected function inAnotherLanguage(\Closure $read): mixed
    {
        $request = Request::create('/de/');
        $request->setLocale('de');
        $this->requests()->push($request);

        try {
            return $read();
        } finally {
            $this->requests()->pop();
        }
    }

    protected function withNoRequest(\Closure $read): mixed
    {
        $kept = [];

        while (null !== $request = $this->requests()->pop()) {
            $kept[] = $request;
        }

        try {
            return $read();
        } finally {
            foreach (array_reverse($kept) as $request) {
                $this->requests()->push($request);
            }
        }
    }

    private function requests(): RequestStack
    {
        $requests = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);

        return $requests;
    }
}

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

namespace App\Tests\Theme;

use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriter;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriters;
use OpenStudio\CmsBundle\Zone\HeaderZone;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use OpenStudio\CmsBundle\Tests\Contract\Theme\PlacesContract;

/**
 * The places the core writes, on the Symfony host: the service of the core, over the tables of the bundle.
 */
final class PlacesTest extends KernelTestCase
{
    use PlacesContract;

    private bool $visiting = false;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->cleanPlaces();
    }

    protected function tearDown(): void
    {
        $this->cleanPlaces();
        foreach (['DEMO_TYPOGRAPHY', 'DEMO_FOOTER_MENU'] as $variable) {
            putenv($variable);
            unset($_SERVER[$variable], $_ENV[$variable]);
        }

        parent::tearDown();
    }

    protected function places(): PlaceWriters
    {
        return self::getContainer()->get('test.'.PlaceWriters::class);
    }

    protected function settings(): SettingStore
    {
        return self::getContainer()->get('test.'.SettingStore::class);
    }

    protected function setTypography(array $values): void
    {
        $this->configure('DEMO_TYPOGRAPHY', [] === $values ? '' : json_encode($values, \JSON_THROW_ON_ERROR));
    }

    protected function setFooterMenu(bool $on): void
    {
        $this->configure('DEMO_FOOTER_MENU', $on ? '1' : '0');
    }

    /**
     * Set in the configuration of the application (`demo/src/Kernel.php` reads it from the environment): the kernel starts again.
     */
    private function configure(string $variable, string $value): void
    {
        putenv($variable.'='.$value);
        $_SERVER[$variable] = $_ENV[$variable] = $value;
        self::ensureKernelShutdown();
        self::bootKernel();
        $this->visiting = false;
    }

    protected function components(): SiteComponentRepository
    {
        return self::getContainer()->get('test.'.SiteComponentRepository::class);
    }

    protected function scripts(): ScriptRows
    {
        return self::getContainer()->get('test.'.ScriptRows::class);
    }

    protected function headerZone(): HeaderZone
    {
        return self::getContainer()->get('test.'.HeaderZone::class);
    }

    protected function zoneContents(): PageContentRows
    {
        return self::getContainer()->get('test.'.PageContentRows::class);
    }

    protected function menus(): MenuRows
    {
        return self::getContainer()->get('test.'.MenuRows::class);
    }

    protected function menuCache(): MenuCache
    {
        return self::getContainer()->get('test.'.MenuCache::class);
    }

    protected function visitIn(string $locale): void
    {
        $stack = self::getContainer()->get(RequestStack::class);

        if ($this->visiting) {
            $stack->pop();
        }

        $request = Request::create('/');
        $request->attributes->set('_cms_locale', $locale);
        $stack->push($request);
        $this->visiting = true;
    }

    protected function writerOf(string $class): PlaceWriter
    {
        $writer = self::getContainer()->get('test.'.$class);
        self::assertInstanceOf(PlaceWriter::class, $writer);

        return $writer;
    }
}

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

namespace OpenStudio\CmsBundle\Tests\Contract\Theme;

use OpenStudio\CmsBundle\Consent\ConsentSettings;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentValidator;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Page\Storage\NewPageContent;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Script\Storage\ScriptValues;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriter;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriters;
use OpenStudio\CmsBundle\Zone\HeaderZone;
use Psr\Log\NullLogger;

/**
 * The rows of "Places a theme offers" that the core writes, played by each host through the service that writes a
 * place: consent only when configured; the three stylesheets in order and on their conditions; the scripts at their
 * placement; the embed script; the header zone in the language of the visitor, nothing unpublished; the footer menu
 * only when on and with entries, a nested entry as a link of its own; a writer that fails skipped. The site is `fr_FR`, then `en_US`.
 *
 * Every case that reads an order or a language holds two of them.
 */
trait PlacesContract
{
    /** @var list<int> */
    private array $scriptIds = [];

    abstract protected function places(): PlaceWriters;

    abstract protected function settings(): SettingStore;

    /**
     * The typography of the site: stored on Thelia, set in the configuration of the application on Symfony.
     *
     * @param array<string, array<string, string>> $values the elements and their styles, none to clear
     */
    abstract protected function setTypography(array $values): void;

    /** Whether the footer menu is written: stored on Thelia, set in the configuration of the application on Symfony. */
    abstract protected function setFooterMenu(bool $on): void;

    abstract protected function components(): SiteComponentRepository;

    abstract protected function scripts(): ScriptRows;

    abstract protected function headerZone(): HeaderZone;

    abstract protected function zoneContents(): PageContentRows;

    abstract protected function menus(): MenuRows;

    abstract protected function menuCache(): MenuCache;

    /** The visitor reads the site in this language from now on. */
    abstract protected function visitIn(string $locale): void;

    /** A writer of the core by its class, as the container holds it. */
    abstract protected function writerOf(string $class): PlaceWriter;

    /** What the host puts back after a case: the scripts, the sheet and typography, the settings. */
    protected function cleanPlaces(): void
    {
        foreach ($this->scriptIds as $id) {
            $this->scripts()->remove($id);
        }

        $this->scriptIds = [];
        $this->components()->delete('PriceTable');
        $this->setTypography([]);
        $this->settings()->delete(ConsentSettings::CLIENT_ID);
        $this->settings()->delete(ConsentSettings::COOKIES_VERSION);
        $this->setFooterMenu(false);
        $this->visitIn('fr_FR');
    }

    public function testNoConsentLayerIsWrittenUntilAPlatformIsConfigured(): void
    {
        $this->cleanPlaces();

        self::assertSame('', $this->places()->write('layout.head.top'));

        $this->settings()->set(ConsentSettings::CLIENT_ID, 'a1b2c3');
        $this->settings()->set(ConsentSettings::COOKIES_VERSION, 'site-2026');
        $written = $this->places()->write('layout.head.top');

        self::assertStringContainsString('clientId: "a1b2c3"', $written);
        self::assertStringContainsString('cookiesVersion: "site-2026"', $written);
        self::assertStringContainsString('"google_analytics":["analytics_storage"]', $written, 'The map of the vendors and their signals.');
        self::assertStringContainsString("ad_personalization: 'denied'", $written, 'Every signal of Consent Mode starts denied.');

        foreach (['layout.head.bottom', 'layout.body.top', 'layout.body.bottom', 'layout.footer.top', 'layout.header.bottom'] as $other) {
            self::assertStringNotContainsString('axeptioSettings', $this->places()->write($other), 'The consent layer is written in the head, nowhere else: '.$other);
        }

        self::assertLessThan(strpos($written, 'axeptioSettings'), strpos($written, "gtag('consent', 'default'"), 'The defaults of Consent Mode come before the SDK.');
    }

    public function testTheThreeStylesheetsAreLinkedInOrderAndOnTheirConditions(): void
    {
        $this->cleanPlaces();

        $bare = $this->places()->write('layout.head.bottom');
        self::assertStringContainsString('<link rel="stylesheet" href="/cms/blocks.css?v=', $bare);
        self::assertStringNotContainsString('site-components.css', $bare, 'No component of the site has styles.');
        self::assertStringNotContainsString('site-styles.css', $bare, 'No typography is set.');

        $this->components()->save((new SiteComponentValidator())->validate(new SiteComponent('PriceTable', 'Price table', 'Two to four plans side by side.', [['name' => 'title', 'type' => 'text', 'label' => 'Heading', 'max' => 120]], ['title' => 'Our plans'], '<section>{{ props.title }}</section>', '.price-table { color: red; }')), SiteComponentRepository::STATUS_READY);
        $withComponent = $this->places()->write('layout.head.bottom');
        self::assertStringContainsString('/cms/site-components.css?v=', $withComponent);
        self::assertStringNotContainsString('site-styles.css', $withComponent);

        $this->setTypography(['h1' => ['size' => '2.5rem']]);
        $all = $this->places()->write('layout.head.bottom');

        self::assertLessThan(strpos($all, '/cms/site-components.css'), strpos($all, '/cms/blocks.css'));
        self::assertLessThan(strpos($all, '/cms/site-styles.css'), strpos($all, '/cms/site-components.css'), 'The choices of the site come last: a colour set wins over the default of a block.');

        $this->components()->delete('PriceTable');
        $withTypographyOnly = $this->places()->write('layout.head.bottom');
        self::assertStringNotContainsString('site-components.css', $withTypographyOnly);
        self::assertStringContainsString('/cms/site-styles.css?v=', $withTypographyOnly);
    }

    public function testEachScriptIsWrittenAtItsPlacementAndOnlyThere(): void
    {
        $this->cleanPlaces();
        $this->addScript('head', '<script>mark_head_1();</script>');
        $this->addScript('head', '<script>mark_head_2();</script>');
        $this->addScript('body_top', '<script>mark_top();</script>');
        $this->addScript('body_bottom', '<script>mark_bottom();</script>');

        $head = $this->places()->write('layout.head.bottom');
        $top = $this->places()->write('layout.body.top');
        $bottom = $this->places()->write('layout.body.bottom');

        self::assertStringContainsString('mark_head_1', $head);
        self::assertStringContainsString('mark_head_2', $head);
        self::assertLessThan(strpos($head, 'mark_head_2'), strpos($head, 'mark_head_1'), 'In the order the snippets are stored.');
        self::assertLessThan(strpos($head, '/cms/blocks.css'), strpos($head, 'mark_head_1'), 'The snippets of the head come before the stylesheets.');
        self::assertStringNotContainsString('mark_top', $head.$bottom);
        self::assertStringContainsString('mark_top', $top);
        self::assertStringNotContainsString('mark_head', $top.$bottom);
        self::assertStringContainsString('mark_bottom', $bottom);
        self::assertStringNotContainsString('mark_bottom', $head.$top);
    }

    public function testTheEmbedScriptIsLinkedAtTheEndOfTheBodyBeforeTheScriptsOfTheSite(): void
    {
        $this->cleanPlaces();
        $this->addScript('body_bottom', '<script>mark_bottom();</script>');

        $bottom = $this->places()->write('layout.body.bottom');

        self::assertMatchesRegularExpression('#<script src="/cms/embed\.js\?v=[0-9a-f]+" defer></script>#', $bottom);
        self::assertLessThan(strpos($bottom, 'mark_bottom'), strpos($bottom, '/cms/embed.js'));
        self::assertStringNotContainsString('/cms/embed.js', $this->places()->write('layout.body.top'));
    }

    public function testTheHeaderZoneIsWrittenInTheLanguageOfTheVisitorOnceItIsPublished(): void
    {
        $this->cleanPlaces();
        $zone = $this->headerZone()->ensure();
        $this->zoneContents()->create(new NewPageContent($zone->id, 'fr_FR', draftHtml: '<p>Brouillon en français</p>'));

        self::assertSame('', $this->places()->write('layout.header.bottom'), 'A draft is written nowhere.');

        $this->zoneContents()->publish($zone->id, 'fr_FR', new ContentSnapshot(null, '<p>Soldes en français</p><div data-cms-partial="cms-menu" data-props="{}"></div>', null));
        $this->zoneContents()->create(new NewPageContent($zone->id, 'en_US', draftHtml: '<p>Draft in English</p>'));
        $this->zoneContents()->publish($zone->id, 'en_US', new ContentSnapshot(null, '<p>Sale in English</p>', null));

        $french = $this->places()->write('layout.header.bottom');
        $this->visitIn('en_US');
        $english = $this->places()->write('layout.header.bottom');
        $this->visitIn('fr_FR');

        self::assertStringStartsWith('<div class="cms-zone cms-zone--header">', $french);
        self::assertStringContainsString('Soldes en français', $french);
        self::assertStringNotContainsString('data-cms-partial', $french, 'The dynamic blocks of the zone are drawn when it is written, as on a page.');
        self::assertStringNotContainsString('Sale in English', $french);
        self::assertStringContainsString('Sale in English', $english);
        self::assertStringNotContainsString('Soldes en français', $english);

        $this->zoneContents()->takeOffline($zone->id, 'en_US');
        $this->visitIn('en_US');
        self::assertSame('', $this->places()->write('layout.header.bottom'), 'A language with no published zone gets none.');
        $this->visitIn('fr_FR');
        $this->zoneContents()->takeOffline($zone->id, 'fr_FR');
        self::assertSame('', $this->places()->write('layout.header.bottom'));
    }

    public function testTheFooterMenuIsWrittenOnlyWhenOnAndWithEntriesWithANestedEntryAsALinkOfItsOwn(): void
    {
        $this->cleanPlaces();
        $this->setFooterMenu(true);
        $menu = $this->menus()->menuOf('footer', '');
        $menuId = null === $menu ? $this->menus()->addMenu('footer', '', true) : $menu->id;
        $this->menus()->clearEntries($menuId);
        $this->menuCache()->invalidate();

        self::assertSame('', $this->places()->write('layout.footer.top'), 'On, but the menu has no entry.');

        $contact = $this->menus()->addEntry($menuId, new MenuEntryValues(0, 1, 'url', null, 'https://example.com/contact', true), ['fr_FR' => 'Contact', 'en_US' => 'Contact us']);
        $this->menus()->addEntry($menuId, new MenuEntryValues($contact, 1, 'url', null, 'https://example.com/plans'), ['fr_FR' => 'Nos offres', 'en_US' => 'Our plans']);
        $group = $this->menus()->addEntry($menuId, new MenuEntryValues(0, 2, 'none'), ['fr_FR' => 'Groupe sans lien', 'en_US' => 'Group with no link']);
        $this->menus()->addEntry($menuId, new MenuEntryValues($group, 1, 'url', null, 'https://example.com/q?a=1&b=2'), ['fr_FR' => 'Q&R <b>', 'en_US' => 'Q&A']);
        $this->menuCache()->invalidate();

        $french = $this->places()->write('layout.footer.top');
        $this->visitIn('en_US');
        $english = $this->places()->write('layout.footer.top');
        $this->visitIn('fr_FR');

        self::assertSame(1, substr_count($french, '<nav class="cms-menu cms-menu--footer">'));
        self::assertStringNotContainsString('Groupe sans lien', $french, 'A heading has no link: only its entries are written.');
        self::assertStringContainsString('<a class="cms-menu__link" href="https://example.com/q?a=1&amp;b=2">Q&amp;R &lt;b&gt;</a>', $french, 'The address and the label are escaped.');
        self::assertStringContainsString('<a class="cms-menu__link" href="https://example.com/plans">Nos offres</a>', $french, 'Only an entry that asks for it opens a new tab.');
        // A nested entry is written as a link of its own, after its parent (the list it opens is a second `ul`, as on main).
        self::assertSame(3, substr_count($french, '<li class="cms-menu__item">'));
        self::assertLessThan(strpos($french, 'Nos offres'), strpos($french, 'Contact'));
        self::assertStringContainsString('href="https://example.com/contact" target="_blank" rel="noopener"', $french);
        self::assertStringContainsString('Our plans', $english);
        self::assertStringNotContainsString('Nos offres', $english, 'The labels of the language of the visitor.');

        $this->setFooterMenu(false);
        self::assertSame('', $this->places()->write('layout.footer.top'), 'Off: the theme draws the menu itself.');

        $this->menus()->clearEntries($menuId);
        $this->menuCache()->invalidate();
    }

    public function testAPlaceNoWriterWritesIsEmpty(): void
    {
        self::assertFalse($this->places()->writes('layout.nowhere'));
        self::assertSame('', $this->places()->write('layout.nowhere', ['a' => 1]));
        self::assertTrue($this->places()->writes('layout.head.top'));
    }

    public function testAWriterThatFailsIsSkippedAndTheOthersWrite(): void
    {
        $this->cleanPlaces();
        $failing = new class implements PlaceWriter {
            public function writes(string $place): bool
            {
                return 'layout.head.bottom' === $place;
            }

            public function write(string $place, array $parameters): string
            {
                throw new \RuntimeException('a failing writer');
            }
        };
        $styles = $this->writerOf(\OpenStudio\CmsBundle\Settings\SiteStylesPlaceWriter::class);

        self::assertStringContainsString('/cms/blocks.css', (new PlaceWriters(false, new NullLogger(), [$failing, $styles]))->write('layout.head.bottom'));
        self::assertStringContainsString('/cms/blocks.css', (new PlaceWriters(false, new NullLogger(), [$styles, $failing]))->write('layout.head.bottom'));

        $this->expectException(\RuntimeException::class);
        (new PlaceWriters(true, new NullLogger(), [$styles, $failing]))->write('layout.head.bottom');
    }

    private function addScript(string $placement, string $content): void
    {
        $this->scriptIds[] = $this->scripts()->add(new ScriptValues('Snippet', $placement, null, true, $content, null), null);
    }
}

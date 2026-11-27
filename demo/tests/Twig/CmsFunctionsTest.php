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

namespace App\Tests\Twig;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Generation\GeneratorSettings;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Page\Document\PageDocumentText;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTypeRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * The functions of the module a theme calls, on a Symfony host: the same Twig extension as on Thelia (it is the core's), each
 * called from a template.
 */
final class CmsFunctionsTest extends KernelTestCase
{
    /** @var array<string, int> */
    private array $pages = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->clean();
        $connection = $this->connection();
        $connection->insert(DbalPageTypeRows::TABLE, ['code' => 'recipe', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00', 'fields' => '[{"code":"servings","kind":"integer","labels":{"fr_FR":"Personnes","en_US":"Servings"}}]']);

        foreach (['Tarte' => 'recipe', 'Soupe' => 'recipe', 'Contact' => 'default'] as $title => $type) {
            $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1, 'page_type' => $type, 'fields' => 'recipe' === $type ? '{"servings":4}' : null]);
            $id = (int) $connection->lastInsertId();
            $this->pages[$title] = $id;
            $addresses = self::getContainer()->get('test.'.PageAddresses::class);
            self::assertInstanceOf(PageAddresses::class, $addresses);

            // The recipes are published in English too (the title of the English page is the one of the French with a mark).
            foreach (['fr_FR' => $title, 'en_US' => 'recipe' === $type ? $title.' EN' : null] as $locale => $text) {
                if (null === $text) {
                    continue;
                }

                $connection->insert(DbalPageRows::TEXTS, ['id' => $id, 'locale' => $locale, 'title' => $text]);
                $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $id, 'locale' => $locale, 'published_html' => '<p>'.$text.'</p>', 'published_at' => '2026-01-02 10:00:00']);
                $addresses->write($id, $locale, strtolower($title).('en_US' === $locale ? '-en' : ''));
            }
        }
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    public function testThePagesOfATypeAreListedAsCardsInTheLanguageGiven(): void
    {
        self::assertSame('Soupe,Tarte', $this->render('{% set cards = cms_pages_of_type("recipe", {}, "fr_FR") %}{{ cards|map(c => c.title)|sort|join(",") }}'));
        self::assertSame('Soupe EN,Tarte EN', $this->render('{% set cards = cms_pages_of_type("recipe", {}, "en_US") %}{{ cards|map(c => c.title)|sort|join(",") }}'));
        self::assertSame('0', $this->render('{{ cms_pages_of_type("default", {}, "en_US")|length }}'), 'A language the pages are not published in has none.');
        self::assertSame('0', $this->render('{{ cms_pages_of_type("nothing", {}, "fr_FR")|length }}'));
    }

    public function testTheFieldsOfACardAreLabelledInTheLanguageOfTheCardNotOfTheVisitor(): void
    {
        // The visitor reads French (no request); the cards are the English ones.
        self::assertSame('Servings', $this->render('{% set cards = cms_pages_of_type("recipe", {}, "en_US") %}{{ cms_page_fields(cards|first)|first.label }}'));
        self::assertSame('Personnes', $this->render('{% set cards = cms_pages_of_type("recipe", {}, "fr_FR") %}{{ cms_page_fields(cards|first)|first.label }}'));
        self::assertSame('0', $this->render('{% set cards = cms_pages_of_type("default", {}, "fr_FR") %}{{ cms_page_fields(cards|first)|length }}'), 'A page of a type with no field.');
    }

    public function testTheHeadingOfTheDocumentsAndTheSentenceOfTheMarkFollowTheLanguageGivenNotTheVisitor(): void
    {
        $documents = self::getContainer()->get('test.'.PageDocuments::class);
        self::assertInstanceOf(PageDocuments::class, $documents);
        $documents->add($this->pages['Tarte'], 'notice-abc.pdf', 'Notice.pdf', 'application/pdf', 15, 1, ['fr_FR' => new PageDocumentText('Notice française'), 'en_US' => new PageDocumentText('English leaflet')]);
        $id = $this->pages['Tarte'];

        self::assertStringContainsString('Documents to download', $this->render('{{ cms_page_documents_block('.$id.', "en_US") }}'));
        self::assertStringContainsString('Documents à télécharger', $this->render('{{ cms_page_documents_block('.$id.', "fr_FR") }}'));
        self::assertSame(1, \count(explode('<section', $this->render('{{ cms_page_documents_block('.$id.', "en_US") }}'))) - 1);
        self::assertSame('', $this->render('{{ cms_page_documents_block(0, "en_US") }}'));
        self::assertSame('English leaflet|Notice française', $this->render('{{ cms_page_documents('.$id.', "en_US")|first.title }}|{{ cms_page_documents('.$id.', "fr_FR")|first.title }}'), 'The texts of the language given, never another one.');

        $store = self::getContainer()->get('test.'.SettingStore::class);
        self::assertInstanceOf(SettingStore::class, $store);
        $store->set(GeneratorSettings::AI_LABEL, '1');
        $mark = '{"ai_generated":true,"usage":"theliacms.page_generation","model":"model-x","generated_at":"2026-01-02T03:04:05+00:00","log_id":7}';

        self::assertSame('Content generated by an AI (model-x) on 2026-01-02.', $this->render("{{ cms_ai_label('".$mark."', 'en_US') }}"));
        self::assertSame('Contenu généré par une IA (model-x) le 2026-01-02.', $this->render("{{ cms_ai_label('".$mark."', 'fr_FR') }}"));
        self::assertSame('', $this->render("{{ cms_ai_label('not a mark', 'fr_FR') }}"));
        $store->set(GeneratorSettings::AI_LABEL, '0');
        self::assertSame('', $this->render("{{ cms_ai_label('".$mark."', 'en_US') }}"));
    }

    public function testATypeDescribesItselfAndAnUnknownTagListsNothing(): void
    {
        self::assertSame('recipe', $this->render('{{ cms_page_type("recipe", "fr_FR").code }}'));
        self::assertSame('0', $this->render('{{ cms_pages_tagged("no-such-tag", "fr_FR")|length }}'));
    }

    public function testTheMenuOfTheThemeIsReadInTheLanguageAskedFor(): void
    {
        $menus = self::getContainer()->get('test.'.MenuRows::class);
        self::assertInstanceOf(MenuRows::class, $menus);
        $menu = $menus->menuOf('main', '');
        $menuId = null === $menu ? $menus->addMenu('main', '', true) : $menu->id;
        $menus->clearEntries($menuId);
        $menus->addEntry($menuId, new MenuEntryValues(0, 1, 'url', null, 'https://example.com/contact'), ['fr_FR' => 'Nous écrire', 'en_US' => 'Write us']);
        $cache = self::getContainer()->get('test.'.MenuCache::class);
        self::assertInstanceOf(MenuCache::class, $cache);
        $cache->invalidate();

        self::assertSame('Nous écrire=https://example.com/contact', $this->render('{% for entry in cms_menu("main", "fr_FR") %}{{ entry.label }}={{ entry.url }}{% endfor %}'));
        self::assertSame('Write us', $this->render('{% for entry in cms_menu("main", "en_US") %}{{ entry.label }}{% endfor %}'));
        self::assertSame('0', $this->render('{{ cms_menu("none", "fr_FR")|length }}'));
    }

    public function testASectionIsDrawnByItsNameAndAnUnknownOneDrawsNothing(): void
    {
        self::assertStringContainsString('cms-richtext', $this->render('{{ cms_section("cms:richtext", {html: "<p>Texte</p>"}, "fr_FR") }}'));
        self::assertSame('', $this->render('{{ cms_section("cms:nothing", {}, "fr_FR") }}'));
        self::assertStringContainsString('cms:richtext', $this->render('{{ cms_catalogue()|map(s => s.name)|join(",") }}'));
    }

    public function testAnImageWithNoFileHasNoAttributesAndTheIconsAreListed(): void
    {
        self::assertSame('0', $this->render('{{ cms_image_attributes(null)|length }}'));
        self::assertSame('array', $this->render('{{ cms_theme_icons() is iterable ? "array" : "no" }}'));
        self::assertSame('array', $this->render('{{ cms_library_icons() is iterable ? "array" : "no" }}'));
    }

    public function testTheIconOfTheSiteIsOfferedOnlyWhenAFileExists(): void
    {
        // The environment is read when the service is built: nothing has asked for the icon yet in this kernel (the case without one is in SiteModeDefaultTest).
        $icon = sys_get_temp_dir().'/openstudio-cms-demo/icon-functions.png';
        file_put_contents($icon, 'icon');
        putenv('DEMO_SITE_ICON='.$icon);
        $_SERVER['DEMO_SITE_ICON'] = $_ENV['DEMO_SITE_ICON'] = $icon;

        try {
            self::assertSame('/site-icon', $this->render('{{ cms_site_icon() ?? "none" }}'));
        } finally {
            unlink($icon);
            putenv('DEMO_SITE_ICON');
            unset($_SERVER['DEMO_SITE_ICON'], $_ENV['DEMO_SITE_ICON']);
        }
    }

    private function render(string $template): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->createTemplate($template)->render([]);
    }

    private function clean(): void
    {
        $connection = $this->connection();

        foreach (['cms_page_document', 'cms_setting', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', DbalPageTypeRows::TABLE] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

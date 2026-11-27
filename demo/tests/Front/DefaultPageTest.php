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

namespace App\Tests\Front;

use App\Tests\Support\Html;
use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Generation\GeneratorSettings;
use OpenStudio\CmsBundle\Locale\LanguageAlternates;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTypeRows;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The default page of a Symfony host: a page served through the whole cycle with no page template in the theme of the
 * application, so drawn by the page template of the module (`@TheliaCMSModule/front/cmspage.html.twig`) on the default
 * layout of the bundle.
 */
final class DefaultPageTest extends WebTestCase
{
    private const string MARK = '{"ai_generated":true,"usage":"theliacms.page_generation","model":"model-x","generated_at":"2026-01-02T03:04:05+00:00","log_id":7}';

    private int $page = 0;

    private \Symfony\Bundle\FrameworkBundle\KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $connection = $this->connection();

        foreach ([DbalPageContentRows::TABLE, 'cms_page_document_i18n', 'cms_page_document', DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', 'cms_setting', DbalPageTypeRows::TABLE] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }

        $connection->insert(DbalPageTypeRows::TABLE, ['code' => 'recipe', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00', 'fields' => json_encode([
            ['code' => 'servings', 'kind' => 'integer', 'labels' => ['fr_FR' => 'Personnes', 'en_US' => 'Servings']],
            ['code' => 'cooking', 'kind' => 'duration', 'labels' => ['fr_FR' => 'Cuisson', 'en_US' => 'Cooking']],
            ['code' => 'tip', 'kind' => 'text', 'labels' => ['fr_FR' => 'Astuce', 'en_US' => 'Tip'], 'translated' => true],
        ], \JSON_THROW_ON_ERROR)]);
        $this->page = $this->storePage('recipe', ['fr_FR' => 'Tarte', 'en_US' => 'Pie'], mark: self::MARK);
    }

    protected function tearDown(): void
    {
        $connection = $this->connection();

        foreach (['cms_page_document', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', 'cms_setting', DbalPageTypeRows::TABLE] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }

        parent::tearDown();
    }

    public function testThePageIsDrawnByTheTemplateOfTheModuleWithItsTitleAsTheOnlyLevelOneHeading(): void
    {
        $page = $this->visit('/p-fr');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame(1, $page->count('//h1'));
        self::assertSame('Tarte', $page->text('//h1'));
        self::assertSame('cms-page cms-page--recipe', $page->attribute('//body', 'class'));
        self::assertStringContainsString('Corps Tarte', $page->text(Html::with('cms-page__content', 'article')));
        self::assertSame(1, $page->count(Html::with('cms-page-content', 'article')), 'The class the global styles of the site are scoped to.');
        self::assertSame('Tarte', $page->text(Html::with('cms-page__header', 'header').'/h1'), 'The title band: the title inside the header of the page.');
    }

    public function testTheFieldsOfTheTypeAreListedInTheLanguageOfThePage(): void
    {
        $french = $this->visit('/p-fr');

        self::assertSame(['Personnes', 'Cuisson', 'Astuce'], $french->texts('//dl[@class="cms-page__fields"]//dt'));
        self::assertSame(['4', '1 h 30 min', 'Servir tiède'], $french->texts('//dl[@class="cms-page__fields"]//dd'), 'The value as a visitor reads it ("1 h 30 min"), not the stored 90.');
        self::assertSame(1, $french->count(Html::with('cms-page__field--servings')));
        self::assertSame(1, $french->count(Html::with('cms-page__field--tip')));

        $english = $this->visit('/p-en');

        self::assertSame(['Servings', 'Cooking', 'Tip'], $english->texts('//dl[@class="cms-page__fields"]//dt'));
        self::assertSame(['4', '1 h 30 min', 'Serve warm'], $english->texts('//dl[@class="cms-page__fields"]//dd'));
    }

    public function testTheFilesOfThePageAreListedInTheBlockOfTheDocuments(): void
    {
        $this->documents()->add($this->page, 'notice-abc.pdf', 'Notice.pdf', 'application/pdf', 15, 1);
        $this->documents()->add($this->page, 'tarifs-abc.zip', 'Tarifs.zip', 'application/zip', 2048, 2);

        $french = $this->visit('/p-fr');

        self::assertSame(1, $french->count(Html::with('cms-documents', 'section')));
        self::assertSame(2, $french->count(Html::with('cms-documents__item')));
        self::assertSame('Documents à télécharger', $french->text(Html::with('cms-documents__title')));
        self::assertStringContainsString('PDF · ', $french->texts(Html::with('cms-documents__item'))[0]);
        self::assertStringContainsString('ZIP · 2 KB', $french->texts(Html::with('cms-documents__item'))[1]);
        self::assertSame('Documents to download', $this->visit('/p-en')->text(Html::with('cms-documents__title')));
    }

    public function testThePageWithNoFileHasNoDocumentsBlock(): void
    {
        self::assertSame(0, $this->visit('/p-fr')->count(Html::with('cms-documents')));
    }

    public function testTheMarkOfAGeneratedPageIsPrintedAsAttributesAndTheSentenceOnlyWhenTheSiteShowsIt(): void
    {
        $page = $this->visit('/p-fr');
        $article = Html::with('cms-page__content', 'article');

        self::assertSame('true', $page->attribute($article, 'data-ai-generated'));
        self::assertSame('theliacms.page_generation', $page->attribute($article, 'data-ai-usage'));
        self::assertSame('model-x', $page->attribute($article, 'data-ai-model'));
        self::assertSame('2026-01-02T03:04:05+00:00', $page->attribute($article, 'data-ai-generated-at'));
        self::assertSame(0, $page->count(Html::with('cms-page__ai-label')), 'Off by default.');

        $this->settings()->set(GeneratorSettings::AI_LABEL, '1');

        self::assertSame('Contenu généré par une IA (model-x) le 2026-01-02.', $this->visit('/p-fr')->text(Html::with('cms-page__ai-label', 'p')));
        self::assertSame('Content generated by an AI (model-x) on 2026-01-02.', $this->visit('/p-en')->text(Html::with('cms-page__ai-label', 'p')));
    }

    public function testAPageNobodyGeneratedHasNoMarkAndATypeWithNoFieldHasNoList(): void
    {
        $this->storePage('default', ['fr_FR' => 'Simple'], mark: null, address: 'simple');
        $this->settings()->set(GeneratorSettings::AI_LABEL, '1');
        $page = $this->visit('/simple');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertNull($page->attribute(Html::with('cms-page__content', 'article'), 'data-ai-generated'));
        self::assertSame(0, $page->count(Html::with('cms-page__ai-label')));
        self::assertSame(0, $page->count('//dl'));
    }

    public function testThePlacesOfThePageTemplateAreWrittenWhereItFiresThem(): void
    {
        $page = $this->visit('/p-fr');
        $marks = static fn (array $nodes): array => array_map(static fn (\DOMElement $node): string => $node->getAttribute('data-place').':'.$node->getAttribute('data-page'), $nodes);

        self::assertSame(['cmspage.content.before:'.$this->page, 'cmspage.content.after:'.$this->page], $marks($page->all(Html::with('cms-page__content', 'article').'//i[@data-place]')), 'Around the content, inside the article.');
        self::assertSame(['cmspage.top:'.$this->page, 'cmspage.bottom:'.$this->page], $marks($page->all('//body/i[@data-place]')), 'Around the page.');

        $html = (string) $this->client->getResponse()->getContent();
        self::assertLessThan(strpos($html, 'cms-page__title'), strpos($html, 'cmspage.top'));
        self::assertGreaterThan(strpos($html, 'cms-page__content'), strpos($html, 'cmspage.content.before'));
        self::assertLessThan(strpos($html, 'cmspage.content.after'), strpos($html, 'Corps Tarte'));
        self::assertGreaterThan(strpos($html, 'cmspage.content.after'), strpos($html, 'cmspage.bottom'));
    }

    public function testTheTitleBandIsHiddenWhenThePageOpensOnItsSections(): void
    {
        $this->connection()->update(DbalPageRows::TABLE, ['title_band' => 0], ['id' => $this->page]);
        $page = $this->visit('/p-fr');

        self::assertSame(1, $page->count('//h1'));
        self::assertSame('cms-page__title cms-page__title--hidden', $page->attribute('//h1', 'class'));
        self::assertSame(0, $page->count(Html::with('cms-page__header', 'header')));
    }

    public function testTheLayoutDrawsTheSwitcherWithOneLinkPerLanguageThePageIsLiveIn(): void
    {
        $french = $this->visit('/p-fr');

        self::assertSame(1, $french->count(Html::with('cms-languages', 'nav')));
        self::assertSame(['Français', 'English'], $french->texts(Html::with('cms-languages', 'nav').'/a'));
        self::assertSame(['fr', 'en'], array_map(static fn (\DOMElement $link): string => $link->getAttribute('hreflang'), $french->all(Html::with('cms-languages', 'nav').'/a')));
        self::assertSame(['/p-fr', '/p-en'], array_map(static fn (\DOMElement $link): string => (string) parse_url($link->getAttribute('href'), \PHP_URL_PATH), $french->all(Html::with('cms-languages', 'nav').'/a')));
        self::assertSame(['true', ''], array_map(static fn (\DOMElement $link): string => $link->getAttribute('aria-current'), $french->all(Html::with('cms-languages', 'nav').'/a')), 'The page is French.');

        // A page of one language has no switcher to draw: one link is no choice.
        $this->storePage('default', ['fr_FR' => 'Seule'], mark: null, address: 'seule');

        self::assertSame(0, $this->visit('/seule')->count(Html::with('cms-languages', 'nav')));
    }

    public function testARequestThatIsNotAPageIsOfferedTheHomePageOfEachLanguageOrNothing(): void
    {
        self::assertSame([], $this->alternatesOfARoute(), 'No home page set.');

        $this->settings()->set(CmsSettings::HOME_PAGE, (string) $this->page);

        $alternates = $this->alternatesOfARoute();

        self::assertSame(['fr_FR', 'en_US'], array_column($alternates, 'locale'));
        self::assertSame(['/', '/p-en'], array_map(static fn (array $alternate): string => (string) parse_url($alternate['url'], \PHP_URL_PATH), $alternates), 'French on the root, English on its own address.');
        self::assertSame([true, false], array_column($alternates, 'current'));

        $this->connection()->delete(DbalPageContentRows::TABLE, ['page_id' => $this->page, 'locale' => 'en_US']);

        self::assertSame(['fr_FR'], array_column($this->alternatesOfARoute(), 'locale'), 'A language with no home page is left out.');
    }

    public function testThePageHasNoTemplateInTheThemeOfTheApplication(): void
    {
        $folders = self::getContainer()->getParameter('openstudio_cms.theme_directories');
        self::assertIsArray($folders);

        foreach ($folders as $folder) {
            self::assertFileDoesNotExist($folder.'/cmspage.html.twig', 'The page template is the one of the module.');
        }
    }

    /**
     * @return list<array{locale: string, code: string, title: string, url: string, current: bool}>
     */
    private function alternatesOfARoute(): array
    {
        $stack = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $stack);
        $stack->push(Request::create('/an-application-route'));

        try {
            $alternates = self::getContainer()->get('test.'.LanguageAlternates::class);
            self::assertInstanceOf(LanguageAlternates::class, $alternates);

            return $alternates->all();
        } finally {
            $stack->pop();
        }
    }

    private function visit(string $uri): Html
    {
        $this->client->request('GET', $uri);

        return new Html((string) $this->client->getResponse()->getContent());
    }

    /**
     * @param array<string, string> $titles by locale
     */
    private function storePage(string $type, array $titles, ?string $mark, ?string $address = null): int
    {
        $connection = $this->connection();
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1, 'page_type' => $type, 'title_band' => 1, 'fields' => 'recipe' === $type ? '{"servings":4,"cooking":90}' : null]);
        $id = (int) $connection->lastInsertId();
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);

        foreach ($titles as $locale => $title) {
            $tip = 'fr_FR' === $locale ? 'Servir tiède' : 'Serve warm';
            $connection->insert(DbalPageRows::TEXTS, ['id' => $id, 'locale' => $locale, 'title' => $title, 'translated_fields' => 'recipe' === $type ? json_encode(['tip' => $tip], \JSON_THROW_ON_ERROR) : null]);
            $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $id, 'locale' => $locale, 'published_html' => '<p>Corps '.$title.'</p>', 'published_at' => '2026-01-02 10:00:00', 'published_provenance' => $mark]);
            $addresses->write($id, $locale, $address ?? 'p-'.strtolower(substr($locale, 0, 2)));
        }

        return $id;
    }

    private function documents(): PageDocuments
    {
        $documents = self::getContainer()->get('test.'.PageDocuments::class);
        self::assertInstanceOf(PageDocuments::class, $documents);

        return $documents;
    }

    private function settings(): SettingStore
    {
        $store = self::getContainer()->get('test.'.SettingStore::class);
        self::assertInstanceOf(SettingStore::class, $store);

        return $store;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

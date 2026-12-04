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

namespace App\Tests\Admin;

use App\Ai\DemonstrationPlatform;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Symfony\Content\DbalComponentRows;
use OpenStudio\CmsBundle\Symfony\Generation\DbalGenerationLedger;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The screens of the generator on the platform of demonstration (`DEMO_AI=demo`), with no answer given by the test: the
 * platform answers what each screen asks, and the generator that receives it accepts it. A page written from a brief
 * (with the form and as a stream), changed, a section written again, a language written from another, a text, a
 * component asked for the page and for the whole site.
 */
final class DemonstrationScreensTest extends WebTestCase
{
    use ScreenHost;

    private const string LOCALE = 'fr_FR';

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $_SERVER['DEMO_AI'] = $_ENV['DEMO_AI'] = 'demo';
        putenv('DEMO_AI=demo');
        $this->startScreenHost();
        $this->client->disableReboot();
        $this->clean();
        $catalog = $this->service('test.'.SectionCatalog::class);
        self::assertInstanceOf(SectionCatalog::class, $catalog);
        $catalog->reset();
    }

    protected function tearDown(): void
    {
        $this->clean();
        unset($_SERVER['DEMO_AI'], $_ENV['DEMO_AI']);
        putenv('DEMO_AI');

        parent::tearDown();
    }

    public function testABriefWritesAPageThatTakesUpTheBriefAndTheDraftIsReadBack(): void
    {
        $id = $this->givenAPage('Chocolatiers', []);
        $form = $this->openScreen($this->contentUrl($id))->filterXPath('//*[@data-testid="cms-content-brief"]//form[@data-cms-generate]')->form();
        $form['cms_brief[text]'] = 'Les chocolatiers de la ville. Fèves torréfiées sur place. Ateliers le samedi.';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertMatchesRegularExpression(\sprintf('#/admin/cms/pages/%d/content\?.*done=\d+#', $id), $this->lastLocation());

        $draft = $this->draft($id);
        self::assertSame(['intro-title', 'intro', 'points-title', 'points'], array_map(static fn (Section $section): string => $section->id, $draft->sections));
        self::assertSame(['cms:heading', 'cms:richtext', 'cms:heading', 'cms:richtext'], array_map(static fn (Section $section): string => $section->component, $draft->sections));
        $html = (string) $this->draftHtml($id);
        self::assertStringContainsString('chocolatiers', $html, 'The brief was read.');
        self::assertStringContainsString('<li>Ateliers le samedi</li>', $html, 'Each sentence of the brief is a point.');

        $screen = $this->openScreen($this->lastLocation());
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-content-error"]')->count());
    }

    public function testABriefAsksedAsAStreamEndsOnDoneAndWritesTheSameDraft(): void
    {
        $id = $this->givenAPage('Flux', []);
        $form = $this->openScreen($this->contentUrl($id))->filterXPath('//*[@data-testid="cms-content-brief"]//form[@data-cms-generate]')->form();
        $form['cms_brief[text]'] = 'Une page sur le fromage affiné en cave.';

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues(), ['HTTP_ACCEPT' => 'text/event-stream', 'HTTP_SEC_FETCH_SITE' => 'same-origin']));
        $body = $this->lastBody();

        self::assertStringContainsString('event: delta', $body, 'The editor sees the text come.');
        self::assertStringContainsString('event: done', $body);
        self::assertStringNotContainsString('event: error', $body);
        self::assertStringContainsString('fromage', (string) $this->draftHtml($id));
    }

    public function testAChangeKeepsTheSectionsAndSaysTheChange(): void
    {
        $id = $this->givenAPage('Révision', [new Section('intro', 'cms:richtext', ['html' => '<p>Avant.</p>'])]);
        $form = $this->openScreen($this->contentUrl($id))->filterXPath('//*[@data-testid="cms-content-change"]//form')->form();
        $form['cms_change[text]'] = 'Ajouter les horaires';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        $html = (string) $this->draftHtml($id);

        self::assertStringContainsString('<p>Avant.</p>', $html, 'What the change does not concern is kept.');
        self::assertStringContainsString('Ajouter les horaires', $html);
        self::assertSame(['intro', 'demo-revision'], array_map(static fn (Section $section): string => $section->id, $this->draft($id)->sections));
    }

    public function testOneSectionIsWrittenAgainInPlace(): void
    {
        $id = $this->givenAPage('Section', [new Section('intro', 'cms:richtext', ['html' => '<p>Longue.</p>']), new Section('end', 'cms:richtext', ['html' => '<p>Fin.</p>'])]);
        $form = $this->openScreen($this->contentUrl($id))->filterXPath('//*[@data-testid="cms-content-sections"]//li[@data-section="intro"]//form[@data-cms-generate]')->form();
        $form['cms_change_intro[text]'] = 'Dire plus court';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        $html = (string) $this->draftHtml($id);

        self::assertStringContainsString('Dire plus court', $html);
        self::assertStringContainsString('<p>Fin.</p>', $html, 'The other section is untouched.');
    }

    public function testALanguageWithoutContentIsWrittenFromTheOtherWithTheSameSections(): void
    {
        $id = $this->givenAPage('Traduction', [new Section('intro', 'cms:richtext', ['html' => '<p>Le texte source.</p>'])]);
        $this->pageWriter()->saveDraft($id, 'en_US', new PageDraft(title: 'Translation'));
        $form = $this->openScreen($this->contentUrl($id, 'en_US'))->filterXPath('//*[@data-testid="cms-content-translate"]//form')->form();

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame(['intro'], array_map(static fn (Section $section): string => $section->id, $this->draft($id, 'en_US')->sections));
    }

    public function testATextIsWrittenFromABrief(): void
    {
        $id = $this->givenAPage('Atelier', [new Section('intro', 'cms:richtext', ['html' => '<p>Un.</p>'])]);
        $meta = $this->openScreen($this->contentUrl($id))->filterXPath('//meta[@name="bo-token"]');
        $headers = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_CSRF_TOKEN' => (string) $meta->attr('content')];

        self::assertSame(200, $this->sendRequest('POST', '/admin/cms/text/generate', ['type' => 'page', 'id' => (string) $id, 'locale' => self::LOCALE, 'field' => 'summary', 'title' => 'Atelier', 'brief' => 'Deux phrases sur l’atelier du samedi. Et une autre.', 'request' => 'f0e1d2c3-b4a5-4968-8776-655443322110'], $headers), $this->lastBody());
        $answer = json_decode($this->lastBody(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertStringContainsString('l’atelier du samedi', (string) $answer['html']);
    }

    public function testAComponentIsAskedForTheSiteAndKept(): void
    {
        $form = $this->openScreen('/admin/cms/components/site/new')->filterXPath('//form[contains(@action, "/admin/cms/components/site/generate")]')->form();
        $form['request'] = 'Un encart pour les horaires.';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertMatchesRegularExpression('#/admin/cms/components/site/candidates/\d+$#', $this->lastLocation());

        $keep = $this->openScreen($this->lastLocation())->filterXPath('//*[@data-testid="cms-site-component-keep"]')->form();
        self::assertSame(302, $this->sendRequest('POST', $keep->getUri(), $keep->getPhpValues()));
        self::assertStringEndsWith('/admin/cms/components/Site:CalloutEncart', $this->lastLocation());
        self::assertSame(SiteComponentRepository::STATUS_READY, $this->siteComponents()->status('CalloutEncart'));

        // A second one under the same name takes another code: the platform reads the components the site holds.
        $again = $this->openScreen('/admin/cms/components/site/new')->filterXPath('//form[contains(@action, "/admin/cms/components/site/generate")]')->form();
        $again['request'] = 'Un encart pour les tarifs.';
        self::assertSame(302, $this->sendRequest('POST', $again->getUri(), $again->getPhpValues()));
        self::assertMatchesRegularExpression('#/admin/cms/components/site/candidates/\d+$#', $this->lastLocation());
    }

    public function testAComponentAskedOnThePageIsKeptAtTheEndOfTheDraft(): void
    {
        $id = $this->givenAPage('Composant', [new Section('intro', 'cms:richtext', ['html' => '<p>Un.</p>'])]);
        $form = $this->openScreen($this->contentUrl($id))->filterXPath('//form[contains(@action, "/content/component/generate")]')->form();
        $form['request'] = 'Un bandeau des tarifs.';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        $keep = $this->openScreen($this->lastLocation())->filterXPath('//*[@data-testid="cms-content-prototype-keep"]')->form();

        self::assertSame(302, $this->sendRequest('POST', $keep->getUri(), $keep->getPhpValues()));
        self::assertSame(['cms:richtext', 'Site:CalloutBandeau'], array_map(static fn (Section $section): string => $section->component, $this->draft($id)->sections));
    }

    public function testThePlatformIsTheOneOfDemonstration(): void
    {
        $platform = $this->service(DemonstrationPlatform::class);
        self::assertInstanceOf(DemonstrationPlatform::class, $platform);
        $id = $this->givenAPage('Modèles', []);
        $form = $this->openScreen($this->contentUrl($id))->filterXPath('//*[@data-testid="cms-content-brief"]//form[@data-cms-generate]')->form();
        $form['cms_brief[text]'] = 'Une page.';
        $this->sendRequest('POST', $form->getUri(), $form->getPhpValues());

        self::assertNotSame([], $platform->calls());
        self::assertStringStartsWith('demo-', $platform->calls()[0]['model']);
    }

    private function siteComponents(): SiteComponentRepository
    {
        $components = $this->service('test.'.SiteComponentRepository::class);
        self::assertInstanceOf(SiteComponentRepository::class, $components);

        return $components;
    }

    private function pageWriter(): CmsPageWriter
    {
        $writer = $this->service('test.'.CmsPageWriter::class);
        self::assertInstanceOf(CmsPageWriter::class, $writer);

        return $writer;
    }

    private function adminPages(): CmsPageAdminRepository
    {
        $pages = $this->service('test.'.CmsPageAdminRepository::class);
        self::assertInstanceOf(CmsPageAdminRepository::class, $pages);

        return $pages;
    }

    /**
     * @param list<Section> $sections
     */
    private function givenAPage(string $title, array $sections): int
    {
        $id = $this->pageWriter()->saveDraft(null, self::LOCALE, new PageDraft(title: $title));

        if ([] !== $sections) {
            $this->pageWriter()->saveContent($id, self::LOCALE, new Document($sections));
        }

        return $id;
    }

    private function contentUrl(int $id, string $locale = self::LOCALE): string
    {
        return \sprintf('/admin/cms/pages/%d/content?edit_locale=%s', $id, $locale);
    }

    private function draft(int $id, string $locale = self::LOCALE): Document
    {
        $page = $this->adminPages()->findLive($id);
        self::assertNotNull($page);
        $draft = $this->adminPages()->draftDocument($page, $locale);
        self::assertNotNull($draft);

        return $draft;
    }

    private function draftHtml(int $id, string $locale = self::LOCALE): ?string
    {
        $page = $this->adminPages()->findLive($id);
        self::assertNotNull($page);

        return $this->adminPages()->draftHtml($page, $locale);
    }

    private function clean(): void
    {
        foreach (['cms_content_step', 'cms_page_revision', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', DbalComponentRows::TABLE, DbalGenerationLedger::TABLE, 'cms_ai_usage_log'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}

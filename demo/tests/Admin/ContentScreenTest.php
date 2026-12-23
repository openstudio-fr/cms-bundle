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

use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Generation\GenerationTargets;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\Admin\GeneratorSettingsHost;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTypeRows;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use OpenStudio\CmsBundle\Tests\Contract\Admin\ContentScreenContract;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The content editor of a page on a Symfony application, in the minimal layout of the bundle: the contract of the
 * screen, and what is this host's own: the sign-in, who may open it, the navigation, the editor reached from the list
 * and no form of the generator, whose routes only the Thelia adapter serves until step 7.
 */
final class ContentScreenTest extends WebTestCase
{
    use ContentScreenContract;
    use ScreenHost;

    protected function setUp(): void
    {
        $this->startScreenHost();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        unset($_SERVER['DEMO_GENERATOR_AVAILABLE'], $_ENV['DEMO_GENERATOR_AVAILABLE']);
        putenv('DEMO_GENERATOR_AVAILABLE');
        unset($_SERVER['DEMO_AI'], $_ENV['DEMO_AI']);
        putenv('DEMO_AI');

        parent::tearDown();
    }

    public function testTheEditorOfThisHostHasNoFormOfTheGeneratorAndNoAddressForOne(): void
    {
        $id = $this->givenAWrittenPage();
        $base = \sprintf('/admin/cms/pages/%d/content', $id);

        $screen = $this->openScreen($base.'?edit_locale=fr_FR');

        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-section-edit-intro"]//form[@data-cms-section-form]')->count(), 'Writing by hand stays.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-content-brief"] | //*[@data-testid="cms-content-change"] | //*[@data-testid="cms-content-generate"] | //form[@data-cms-generate] | //*[@data-testid="cms-content-translate"] | //*[@data-testid="cms-section-rewrite-intro"]')->count(), 'No form of the generator.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-content-prototype-request"]')->count(), 'Nor the prototype of a component.');

        foreach (['generate', 'revise', 'section', 'translate', 'component'] as $route) {
            self::assertSame(0, $screen->filterXPath(\sprintf('//form[contains(@action, "/content/%s")]', $route))->count(), 'Nothing posts to /content/'.$route.'.');
            self::assertSame(404, $this->sendRequest('POST', \sprintf('%s/%s', $base, $route), ['_token' => 'x']), 'The route /content/'.$route.' is not served.');
        }
    }

    /**
     * The step between the availability port and the routes of the generator: a host that says the generator is
     * available (what a screen asks to offer its buttons) and serves none of its routes. No form, no button, no dialog
     * of the generator is drawn, whatever the state of the page.
     */
    public function testTheEditorDrawsNoFormOfTheGeneratorWhereItIsAvailableButItsRoutesAreNotServed(): void
    {
        self::ensureKernelShutdown();
        $_SERVER['DEMO_GENERATOR_AVAILABLE'] = $_ENV['DEMO_GENERATOR_AVAILABLE'] = '1';
        putenv('DEMO_GENERATOR_AVAILABLE=1');
        $this->startScreenHost();
        $this->clean();

        $written = $this->givenAWrittenPage();
        $this->pageWriter()->saveDraft($written, 'en_US', new \OpenStudio\CmsBundle\Page\Admin\PageDraft(title: 'Written by hand'));
        $this->pageWriter()->saveContent($written, 'en_US', new \OpenStudio\CmsBundle\Content\Document([
            new \OpenStudio\CmsBundle\Content\Section('intro', 'cms:richtext', ['html' => '<h2>Intro</h2><p>A text.</p>']),
        ]));
        $empty = $this->pageWriter()->saveDraft(null, 'fr_FR', new \OpenStudio\CmsBundle\Page\Admin\PageDraft(title: 'Vide'));
        $this->pageWriter()->saveDraft($empty, 'en_US', new \OpenStudio\CmsBundle\Page\Admin\PageDraft(title: 'Empty'));
        $this->pageWriter()->saveContent($empty, 'en_US', new \OpenStudio\CmsBundle\Content\Document([
            new \OpenStudio\CmsBundle\Content\Section('intro', 'cms:richtext', ['html' => '<h2>Intro</h2><p>A text.</p>']),
        ]));
        // The language written from the other, then the other changed: the screen would offer to translate it again.
        $this->pageWriter()->saveDraft($written, 'en_US', new \OpenStudio\CmsBundle\Page\Admin\PageDraft(title: 'Written by hand'));
        $form = $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=en_US', $written))->filterXPath('//*[@data-testid="cms-content-translation-attach"]//form')->form();
        $form['source'] = 'fr_FR';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        $this->pageWriter()->saveContent($written, 'fr_FR', new \OpenStudio\CmsBundle\Content\Document([
            new \OpenStudio\CmsBundle\Content\Section('intro', 'cms:richtext', ['html' => '<h2>Intro</h2><p>Un texte qui a changé.</p>']),
        ]));

        $forms = '//*[@data-testid="cms-content-brief"] | //*[@data-testid="cms-content-brief-open"] | //*[@data-testid="cms-content-change"] | //*[@data-testid="cms-content-generate"] | //*[@data-testid="cms-content-revise"] | //form[@data-cms-generate] | //*[@data-testid="cms-content-translate"] | //*[@data-testid="cms-content-translate-btn"] | //*[@data-testid="cms-content-retranslate"] | //*[starts-with(@data-testid, "cms-section-rewrite")] | //*[@data-testid="cms-content-prototype-request"] | //form[contains(@action, "/content/generate") or contains(@action, "/content/revise") or contains(@action, "/content/section") or contains(@action, "/content/translate") or contains(@action, "/content/component")]';

        foreach ([[$written, 'fr_FR'], [$written, 'en_US'], [$empty, 'fr_FR'], [$empty, 'en_US']] as [$id, $locale]) {
            $screen = $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=%s', $id, $locale));

            self::assertSame(0, $screen->filterXPath($forms)->count(), \sprintf('Page %d in %s draws a form of the generator.', $id, $locale));
        }

        self::assertSame(1, $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=en_US', $written))->filterXPath('//*[@data-testid="cms-content-translation-stale"]')->count(), 'The stale translation is told, without the way out through the generator.');
        self::assertSame(1, $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $empty))->filterXPath('//*[@data-testid="cms-content-empty"]')->count());
    }

    public function testALanguageIsNotTiedToADraftWrittenInALanguageTheSiteHasSwitchedOff(): void
    {
        $id = $this->givenAWrittenPage();
        // `de_DE` is declared by this host and not active: a draft it holds is not among the sources offered.
        $this->pageWriter()->saveDraft($id, 'de_DE', new \OpenStudio\CmsBundle\Page\Admin\PageDraft(title: 'Handgeschrieben'));
        $this->pageWriter()->saveContent($id, 'de_DE', new \OpenStudio\CmsBundle\Content\Document([
            new \OpenStudio\CmsBundle\Content\Section('intro', 'cms:richtext', ['html' => '<h2>Intro</h2><p>Ein Text.</p>']),
        ]));
        $screen = $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $id));
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-content-translation-attach"]')->count(), 'No other active language holds a draft.');
        $token = (string) $screen->filterXPath('//form[starts-with(@action, "/admin/cms/pages/")]//input[@name="_token"]')->attr('value');

        self::assertSame(302, $this->sendRequest('POST', \sprintf('/admin/cms/pages/%d/content/translation?edit_locale=fr_FR', $id), ['_token' => $token, 'source' => 'de_DE']));

        self::assertSame(1, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-builder-flash-danger"]')->count(), 'The source is refused.');
        self::assertSame(0, $this->lastScreen()->filterXPath('//*[@data-testid="cms-content-translation-ok"]')->count(), 'Nothing is tied.');
    }

    public function testTheLanguageSwitcherMarksTheLanguageEdited(): void
    {
        $id = $this->givenAWrittenPage();

        foreach (['fr_FR', 'en_US'] as $locale) {
            $screen = $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=%s', $id, $locale));

            self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-language-switcher"]')->count(), 'The language switcher of the bundle.');
            self::assertSame(1, $screen->filterXPath(\sprintf('//*[@data-testid="cms-language-switcher"]//a[@data-testid="cms-language-%s"][@aria-current]', $locale))->count(), 'It marks '.$locale.'.');
            self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-language-switcher"]//a[@aria-current]')->count(), 'And only it.');
        }
    }

    public function testTheEditorOfAnItemOfTheCatalogueIsNotServedByThisHost(): void
    {
        $id = $this->givenAWrittenPage();

        foreach (['content', 'folder', 'category', 'product'] as $type) {
            self::assertSame(404, $this->sendRequest('GET', \sprintf('/admin/cms/catalogue/%s/%d/content', $type, $id)), $type);
        }
    }

    public function testTheEditorIsReachedFromTheListInTheLanguageEdited(): void
    {
        $id = $this->givenAWrittenPage();

        $list = $this->openScreen('/admin/cms/pages?edit_locale=fr_FR');

        self::assertSame(1, $list->filterXPath(\sprintf('//*[@data-testid="cms-page-row-%d"]//a[starts-with(@href, "/admin/cms/pages/%1$d/content?edit_locale=fr_FR")]', $id))->count(), 'The row links to the editor.');
        $link = $list->filterXPath(\sprintf('//*[@data-testid="cms-page-row-%d"]//a[starts-with(@href, "/admin/cms/pages/%1$d/content")]', $id))->link();
        self::assertSame(200, $this->sendRequest('GET', $link->getUri()));
    }

    public function testTheNavigationOfTheHostIsUnchangedByTheEditor(): void
    {
        $id = $this->givenAWrittenPage();

        $links = $this->openScreen('/admin/cms/pages?edit_locale=fr_FR')->filterXPath('//*[@data-testid="bo-nav-cms"]//a');
        $paths = $links->each(static fn (Crawler $link): string => (string) parse_url((string) $link->attr('href'), \PHP_URL_PATH));

        self::assertContains('/admin/cms/pages', $paths, 'The entry of the pages.');
        self::assertSame(\count($paths), \count(array_unique($paths)), 'No entry twice.');
        self::assertNotContains(\sprintf('/admin/cms/pages/%d/content', $id), $paths, 'The editor adds no entry.');
        self::assertSame(0, $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $id))->filterXPath('//*[@data-testid="bo-nav-cms"]')->count(), 'The editor takes the whole page, as on Thelia: no navigation of its own.');
    }

    public function testAnAnonymousVisitorIsSentToTheSignIn(): void
    {
        $id = $this->givenAWrittenPage();
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', \sprintf('/admin/cms/pages/%d/content', $id), [], [], ['HTTP_ACCEPT' => 'text/html']);

        self::assertResponseRedirects(\sprintf('/login?_target_path=/admin/cms/pages/%d/content', $id));
    }

    public function testAnAccountOfTheHostThatIsNoAdministratorOfTheCmsIsRefused(): void
    {
        $id = $this->givenAWrittenPage();
        $this->client->loginUser(new InMemoryUser('customer', 'customer', ['ROLE_USER']), 'main');

        $this->client->request('GET', \sprintf('/admin/cms/pages/%d/content', $id));

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnEditorOpensTheScreenAndChangesTheContent(): void
    {
        $id = $this->givenAWrittenPage();
        $this->client->loginUser(new InMemoryUser('editor', 'editor', ['ROLE_CMS_EDITOR']), 'main');

        $screen = $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $id));
        $form = $screen->filterXPath('//*[@data-testid="cms-section-duplicate-intro"]')->form();

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertCount(2, $this->adminPages()->draftDocument($this->adminPages()->findLive($id) ?? throw new \LogicException('the page'), 'fr_FR')?->sections ?? []);
    }

    public function testWithoutAGeneratorTheThreadLeadsToTheSectionsAndNamesNoAi(): void
    {
        $id = $this->givenAWrittenPage();

        $screen = $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $id));

        self::assertSame('true', $screen->filterXPath('//*[@data-testid="cms-content-tab-sections"]')->attr('aria-selected'), 'The screen opens on the sections.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-thread-closed-sections"]')->count(), 'The thread leads to them.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-thread-closed-reason"] | //*[@data-testid="cms-thread-start"]')->count(), 'It names no AI and promises no brief.');
    }

    /**
     * A profile without the right on the generator is told so only where a generator answers: on a host that serves
     * none of its routes, the notice would name a tool the screen does not have.
     */
    public function testAProfileWithoutTheRightOnTheGeneratorIsNotToldAboutAGeneratorTheHostDoesNotServe(): void
    {
        $id = $this->givenAWrittenPage();
        $this->signInAsViewerOfPages();

        $screen = $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $id));

        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-content-sections"]')->count(), 'The viewer reads the editor.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-content-no-right"]')->count(), 'No notice about the generator.');
    }

    protected function signInAsViewerOfPages(): void
    {
        $this->client->loginUser(new InMemoryUser('viewer', 'viewer', [CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::View))]), 'main');
    }

    protected function signInAsEditorOfPagesWithoutPublication(): void
    {
        // A user of the kernel of the demonstration: the access of the provider is what a request reads.
        $this->client->loginUser(new InMemoryUser('editor-pages', 'editor', [
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::View)),
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::Update)),
        ]), 'main');
    }

    protected function signInAsEditorOfPagesWithPublicationButNotTheGenerator(): void
    {
        // A user of the provider of the kernel (the firewall reads its roles again at every request): every right but the generator.
        $roles = array_map(CmsAttributes::role(...), array_keys(array_filter(CmsAttributes::rights(), static fn (string $of): bool => CmsResources::GENERATE !== $of)));

        $this->client->loginUser(new InMemoryUser('editor-but-generate', 'editor', $roles), 'main');
    }

    protected function startWithTheGeneratorServed(): void
    {
        // The routes of the generator are served where the application runs the AI (the simulated platform).
        $this->startWithTheAi('mock');
    }

    protected function startWithAGeneratorThatCannotWriteAPage(): void
    {
        $this->startWithTheAi('mock-no-page');
    }

    private function startWithTheAi(string $ai): void
    {
        self::ensureKernelShutdown();
        $_SERVER['DEMO_AI'] = $_ENV['DEMO_AI'] = $ai;
        putenv('DEMO_AI='.$ai);
        $this->startScreenHost();
        $this->clean();
    }

    protected function generationHistory(): GenerationHistory
    {
        $service = self::getContainer()->get(GenerationHistory::class);
        self::assertInstanceOf(GenerationHistory::class, $service);

        return $service;
    }

    protected function generatorSettingsHost(): GeneratorSettingsHost
    {
        $service = self::getContainer()->get(GeneratorSettingsHost::class);
        self::assertInstanceOf(GeneratorSettingsHost::class, $service);

        return $service;
    }

    protected function generationTargets(): GenerationTargets
    {
        $service = self::getContainer()->get(GenerationTargets::class);
        self::assertInstanceOf(GenerationTargets::class, $service);

        return $service;
    }

    protected function generationLedger(): GenerationLedger
    {
        $service = self::getContainer()->get(GenerationLedger::class);
        self::assertInstanceOf(GenerationLedger::class, $service);

        return $service;
    }

    protected function pageWriter(): CmsPageWriter
    {
        return $this->testService(CmsPageWriter::class);
    }

    protected function pageTypeWriter(): PageTypeWriter
    {
        return $this->testService(PageTypeWriter::class);
    }

    protected function adminPages(): CmsPageAdminRepository
    {
        return $this->testService(CmsPageAdminRepository::class);
    }

    protected function publishedHtml(int $pageId): ?string
    {
        $html = $this->connection()->fetchOne('SELECT published_html FROM '.DbalPageContentRows::TABLE.' WHERE page_id = ? AND locale = ?', [$pageId, $this->locale()]);

        return \is_string($html) ? $html : null;
    }

    protected function locale(): string
    {
        return 'fr_FR';
    }

    private function givenAWrittenPage(): int
    {
        $id = $this->pageWriter()->saveDraft(null, 'fr_FR', new \OpenStudio\CmsBundle\Page\Admin\PageDraft(title: 'Écrite à la main'));
        $this->pageWriter()->saveContent($id, 'fr_FR', new \OpenStudio\CmsBundle\Content\Document([
            new \OpenStudio\CmsBundle\Content\Section('intro', 'cms:richtext', ['html' => '<h2>Intro</h2><p>Un texte.</p>']),
        ]));

        return $id;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function testService(string $class): object
    {
        $service = self::getContainer()->get('test.'.$class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function clean(): void
    {
        foreach (['cms_content_step', 'cms_page_revision', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, DbalPageTypeRows::TEXTS, DbalPageTypeRows::TABLE, 'cms_address'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}

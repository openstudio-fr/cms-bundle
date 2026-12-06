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

use OpenStudio\CmsBundle\Http\Admin\AdminAssets;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Document\PageDocument;
use OpenStudio\CmsBundle\Page\Document\PageDocumentRepository;
use OpenStudio\CmsBundle\Page\Document\PageDocumentStorage;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaLibrary;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaTags;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTagRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTypeRows;
use OpenStudio\CmsBundle\Symfony\Security\AdministratorIdentifiers;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use OpenStudio\CmsBundle\Tests\Contract\Admin\LinkedPagesScreenContract;
use OpenStudio\CmsBundle\Tests\Contract\Admin\PageDocumentScreenContract;
use OpenStudio\CmsBundle\Tests\Contract\Admin\PageScreenContract;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The page screens on a Symfony application, in the minimal layout of the bundle: the contracts of the list, the
 * settings, the bin, the bulk actions, the documents and the drawers of the pages behind a number, and what is this
 * host's own (the sign-in, the editor, the customer, the upload field and the picker, the links to the content editor,
 * served here since lot 6F2, and the editor itself written by hand, without the generator).
 */
final class PageScreenTest extends WebTestCase
{
    use LinkedPagesScreenContract;
    use PageDocumentScreenContract;
    use PageScreenContract;
    use ScreenHost;

    protected function setUp(): void
    {
        $this->startScreenHost();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    public function testAnAnonymousVisitorOpeningTheListIsSentToTheSignInScreen(): void
    {
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', '/admin/cms/pages', [], [], ['HTTP_ACCEPT' => 'text/html']);

        self::assertResponseRedirects('/login?_target_path=/admin/cms/pages');
    }

    public function testAnAccountOfTheHostThatIsNoAdministratorOfTheCmsIsRefused(): void
    {
        $this->client->loginUser(new InMemoryUser('customer', 'customer', ['ROLE_USER']), 'main');

        $this->client->request('GET', '/admin/cms/pages');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnEditorMayCreateAPage(): void
    {
        $this->client->loginUser(new InMemoryUser('editor', 'editor', ['ROLE_CMS_EDITOR']), 'main');
        $form = $this->openScreen('/admin/cms/pages/new')->filterXPath('//*[@data-testid="cms-page-save"]')->form();
        $form['cms_page[title]'] = 'Écrite par un éditeur';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame('Écrite par un éditeur', $this->pageRows()->textsIn($this->idFromLocation($this->lastLocation()), 'fr_FR')->title);
    }

    public function testThePageFormOffersTheUploadAndThePickerOfTheMediaScreensThisHostServes(): void
    {
        $screen = $this->openScreen('/admin/cms/pages/new');

        self::assertSame(1, $screen->filterXPath('//input[@type="file"][contains(@name, "imageUpload")]')->count(), 'The upload field: the media intake of this host is served.');
        self::assertGreaterThan(0, $screen->filterXPath('//*[@data-cms-image-picker="/admin/cms/media/picker"]')->count(), 'The editor is given the picker.');
        self::assertGreaterThan(0, $screen->filterXPath('//*[@data-cms-image-upload]')->count());
    }

    public function testTheListAndTheSettingsLinkToTheContentEditorInTheLanguageEdited(): void
    {
        $id = $this->pageWriter()->saveDraft(null, 'fr_FR', new \OpenStudio\CmsBundle\Page\Admin\PageDraft(title: 'Avec éditeur de contenu'));
        $content = \sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $id);

        $list = $this->openScreen('/admin/cms/pages?edit_locale=fr_FR');
        $edit = $this->openScreen(\sprintf('/admin/cms/pages/%d?edit_locale=fr_FR', $id));

        self::assertGreaterThan(0, $list->filterXPath(\sprintf('//a[starts-with(@href, "%s")]', $content))->count(), 'The list links to the content editor, served here since lot 6F2.');
        self::assertSame(1, $edit->filterXPath(\sprintf('//a[starts-with(@href, "%s")]', $content))->count(), 'And the settings of the page.');
        self::assertSame(1, $list->filterXPath('//a[starts-with(@aria-label, "Edit the content of")]')->count(), 'The button of the row leads to it.');
        self::assertSame(1, $edit->filterXPath('//script[contains(@src, "media-picker")]')->count(), 'The script of the media picker: its screens are served.');
        self::assertSame(0, $list->filterXPath('//*[@data-testid="cms-native-content-notice"]')->count(), 'No notice of native contents: this host has none.');
    }

    /**
     * The content editor of a page on this host (lot 6F2): the screen in the language edited, its switcher, the form of
     * a section by hand, and no form of the generator, whose routes stay with the Thelia adapter until step 7; a change
     * by hand is written.
     */
    public function testTheContentEditorOfAPageIsWrittenByHandWithoutTheGenerator(): void
    {
        $id = $this->pageWriter()->saveDraft(null, 'fr_FR', new \OpenStudio\CmsBundle\Page\Admin\PageDraft(title: 'Écrite à la main'));
        $this->pageWriter()->saveContent($id, 'fr_FR', new \OpenStudio\CmsBundle\Content\Document([
            new \OpenStudio\CmsBundle\Content\Section('intro', 'cms:richtext', ['html' => '<h2>Intro</h2><p>Un texte.</p>']),
        ]));
        $address = \sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $id);

        $screen = $this->openScreen($address);

        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-page-content"]')->count(), 'The content editor of the page.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-language-switcher"]')->count(), 'The language switcher of the bundle.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-section-edit-intro"]//form[@data-cms-section-form]')->count(), 'The form of the section, by hand.');
        self::assertGreaterThan(0, $screen->filterXPath('//*[@data-testid="cms-section-edit-intro"]//div[contains(@class, "cms-content__field-head")]/label[contains(@class, "form-label")]')->count(), 'The rows of the section theme, their label drawn by the Bootstrap theme of this host (`parent()` through `@CmsAdmin/_form_theme_base`).');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-content-brief"] | //*[@data-testid="cms-content-change"] | //form[@data-cms-generate] | //*[@data-testid="cms-content-translate"]')->count(), 'No form of the generator.');
        foreach (['generate', 'revise', 'section', 'translate', 'component'] as $route) {
            self::assertSame(0, $screen->filterXPath(\sprintf('//form[contains(@action, "/content/%s")]', $route))->count(), 'Nothing posts to /content/'.$route.'.');
        }

        $form = $screen->filterXPath('//*[@data-testid="cms-section-edit-intro"]//form[@data-cms-section-form]')->form();
        $form['cms_section_intro[html]'] = '<h2>Intro</h2><p>Un texte corrigé.</p>';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame($address, $this->lastLocation());
        self::assertStringContainsString('Un texte corrigé.', (string) $this->adminPages()->draftHtml($this->adminPages()->findLive($id) ?? throw new \LogicException('the page'), 'fr_FR'));
    }

    public function testThePagesEntryIsInTheNavigationAndActiveOnTheScreen(): void
    {
        $links = $this->openScreen('/admin/cms/pages')->filterXPath('//*[@data-testid="bo-nav-cms"]//a');

        $paths = $links->each(static fn (Crawler $link): string => (string) parse_url((string) $link->attr('href'), \PHP_URL_PATH));
        self::assertContains('/admin/cms/pages', $paths);
        $position = (int) array_search('/admin/cms/pages', $paths, true);
        self::assertStringContainsString('active', (string) $links->eq($position)->attr('class'));
    }

    /**
     * Lot 6I, seen in a browser: the settings of a page offered their tabs as a bulleted list of bare buttons and showed
     * every panel stacked, the layout having no script for `data-bs-toggle="tab"` (Bootstrap does it on Thelia). The
     * sheet hides the panels that are not active and the script of the layout marks the one a tab names.
     */
    public function testTheTabsOfThePageSettingsAreDrawnAndSwitchedByTheLayout(): void
    {
        $screen = $this->openScreen('/admin/cms/pages/new');

        self::assertGreaterThanOrEqual(3, $screen->filterXPath('//button[@data-bs-toggle="tab"][@data-bs-target]')->count());
        self::assertSame(1, $screen->filterXPath('//div[contains(@class, "tab-content")]/div[contains(@class, "tab-pane")][contains(@class, "active")]')->count(), 'One panel starts shown.');

        $sheet = $this->assetBody((string) $screen->filterXPath('//link[contains(@href, "cms-admin.css")]')->attr('href'));
        self::assertStringContainsString('.tab-content > .tab-pane { display: none; }', $sheet);
        self::assertStringContainsString('.tab-content > .tab-pane.active { display: block; }', $sheet);
        self::assertStringContainsString('.nav-tabs { display: flex;', $sheet);

        $script = $this->assetBody((string) $screen->filterXPath('//script[contains(@src, "cms-admin.js")]')->attr('src'));
        self::assertStringContainsString('[data-bs-toggle="tab"][data-bs-target]', $script);
    }

    public function testTheWarningsOnPagesOnlineLinkThePagesToTheContentEditor(): void
    {
        $sample = $this->pageWriter()->saveDraft(null, 'fr_FR', new \OpenStudio\CmsBundle\Page\Admin\PageDraft(title: 'Texte d\'exemple'));
        $image = $this->pageWriter()->saveDraft(null, 'fr_FR', new \OpenStudio\CmsBundle\Page\Admin\PageDraft(title: 'Image sans description'));
        $this->putOnline($sample, '<p>'.\OpenStudio\CmsBundle\Install\LegalPageTemplates::sentences()[0].'</p>');
        $this->putOnline($image, '<p><img src="/image-library/1/a.jpg"></p>');

        $list = $this->openScreen('/admin/cms/pages');

        foreach (['cms-sample-text-warning' => 'Texte d\'exemple', 'cms-accessibility-warning' => 'Image sans description'] as $testid => $title) {
            $warning = $list->filterXPath(\sprintf('//*[@data-testid="%s"]', $testid));
            self::assertSame(1, $warning->count(), 'The warning is on the list.');
            self::assertStringContainsString($title, $warning->text(''));
            self::assertSame(1, $warning->filterXPath('.//a[contains(@href, "/content?edit_locale=fr_FR")]')->count(), 'A link to the content editor of the page, in its language.');
        }
    }

    protected function signInAsViewerOfPages(): void
    {
        $this->client->loginUser(new InMemoryUser('viewer', 'viewer', [CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::View))]), 'main');
    }

    protected function signInAsEditorOfPagesWhoMayNotDelete(): void
    {
        $this->client->loginUser(new InMemoryUser('editor-pages-no-delete', 'editor', [
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::View)),
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::Update)),
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE_PUBLISH, AccessLevel::View)),
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE_PUBLISH, AccessLevel::Update)),
        ]), 'main');
    }

    protected function signInAsEditorOfPagesWhoMayNotPublish(): void
    {
        $this->client->loginUser(new InMemoryUser('editor-pages-no-publish', 'editor', [
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::View)),
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::Update)),
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE_PUBLISH, AccessLevel::View)),
        ]), 'main');
    }

    protected function signInAsEditorOfPagesWhoMayNotAddMedia(): void
    {
        $this->client->loginUser(new InMemoryUser('editor-pages-no-media-add', 'editor', [
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::View)),
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::Update)),
            CmsAttributes::role(CmsAttributes::of(CmsResources::MEDIA, AccessLevel::View)),
        ]), 'main');
    }

    protected function signInAsEditorOfPages(): int
    {
        $this->client->loginUser(new InMemoryUser('editor-pages', 'editor', [
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::View)),
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::Update)),
        ]), 'main');

        // The number the host gives the account on its first write, kept from then on (`AdministratorIdentifiers::of()`).
        $this->connection()->executeStatement('INSERT INTO '.AdministratorIdentifiers::TABLE.' (user_identifier) VALUES (?) ON DUPLICATE KEY UPDATE user_identifier = user_identifier', ['editor-pages']);

        return (int) $this->connection()->fetchOne('SELECT id FROM '.AdministratorIdentifiers::TABLE.' WHERE user_identifier = ?', ['editor-pages']);
    }

    protected function pageContentRows(): PageContentRows
    {
        return $this->testService(PageContentRows::class);
    }

    protected function sendFormWithFiles(string $url, array $parameters, array $files): int
    {
        $this->client->request('POST', $url, $parameters, $files, ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        return $this->client->getResponse()->getStatusCode();
    }

    protected function datePageCreation(int $page, string $at): void
    {
        $this->connection()->executeStatement('UPDATE '.DbalPageRows::TABLE.' SET created_at = ? WHERE id = ?', [$at, $page]);
    }

    protected function datePageLastChange(int $page, string $at): void
    {
        $this->connection()->executeStatement('UPDATE '.DbalPageRows::TABLE.' SET updated_at = ? WHERE id = ?', [$at, $page]);
        $this->connection()->executeStatement('UPDATE '.DbalPageContentRows::TABLE.' SET updated_at = ? WHERE page_id = ?', ['2000-01-01 00:00:00', $page]);
    }

    protected function datePageDeletion(int $page, string $at): void
    {
        $this->connection()->executeStatement('UPDATE '.DbalPageRows::TABLE.' SET deleted_at = ? WHERE id = ?', [$at, $page]);
    }

    protected function givenAnAccountNamed(string $firstName, string $lastName): int
    {
        // The host keeps no display name: an account is called by its identifier.
        $this->connection()->insert(AdministratorIdentifiers::TABLE, ['user_identifier' => $firstName.' '.$lastName]);

        return (int) $this->connection()->lastInsertId();
    }

    protected function pageLastChangedBy(int $page, int $account): void
    {
        $this->connection()->executeStatement('UPDATE '.DbalPageRows::TABLE.' SET updated_by = ? WHERE id = ?', [$account, $page]);
    }

    protected function removeTheAccount(int $account): void
    {
        $this->connection()->executeStatement('DELETE FROM '.AdministratorIdentifiers::TABLE.' WHERE id = ?', [$account]);
    }

    protected function pageTypeWriter(): PageTypeWriter
    {
        return $this->testService(PageTypeWriter::class);
    }

    protected function settingStore(): SettingStore
    {
        return $this->testService(SettingStore::class);
    }

    protected function say(string $message, array $parameters = []): string
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        // The language the screens speak is the one of the request (`en`), not the one of the pages edited (`fr_FR`).
        return $translator->trans($message, $parameters, TranslationDomain::NAME);
    }

    protected function sendFiles(string $url, array $parameters, array $files, array $server): int
    {
        $this->client->request('POST', $url, $parameters, [] === $files ? [] : ['files' => $files], $server);

        return $this->client->getResponse()->getStatusCode();
    }

    protected function pageRows(): PageRows
    {
        return $this->testService(PageRows::class);
    }

    protected function pageWriter(): CmsPageWriter
    {
        return $this->testService(CmsPageWriter::class);
    }

    protected function adminPages(): CmsPageAdminRepository
    {
        return $this->testService(CmsPageAdminRepository::class);
    }

    protected function pageTags(): PageTagWriter
    {
        return $this->testService(PageTagWriter::class);
    }

    protected function scriptVersion(string $path): string
    {
        return $this->testService(AdminAssets::class)->version($path);
    }

    protected function locale(): string
    {
        return 'fr_FR';
    }

    protected function documentsOf(int $pageId, string $locale): array
    {
        return $this->testService(PageDocumentRepository::class)->forPage($pageId, $locale);
    }

    protected function documentFileExists(PageDocument $document): bool
    {
        return is_file($this->testService(PageDocumentStorage::class)->path($document->file));
    }

    protected function deleteTheFileOf(PageDocument $document): void
    {
        $this->testService(PageDocumentStorage::class)->delete($document->file);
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

    private function putOnline(int $pageId, string $html): void
    {
        $this->connection()->executeStatement('DELETE FROM cms_page_content WHERE page_id = ?', [$pageId]);
        $this->connection()->insert('cms_page_content', ['page_id' => $pageId, 'locale' => 'fr_FR', 'published_html' => $html, 'published_at' => '2026-01-02 10:00:00']);
    }

    private function clean(): void
    {
        foreach (['cms_setting', 'cms_page_document_i18n', 'cms_page_document', DbalPageRows::TEXTS, DbalPageRows::TABLE, DbalPageTagRows::TABLE, DbalPageTypeRows::TEXTS, DbalPageTypeRows::TABLE, AdministratorIdentifiers::TABLE, 'cms_address', DbalMediaTags::LINK_TABLE, DbalMediaLibrary::TEXT_TABLE, DbalMediaLibrary::TABLE, DbalMediaTags::TABLE] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }

    private function assetBody(string $url): string
    {
        $this->client->request('GET', $url);
        $response = $this->client->getResponse();

        return $response instanceof BinaryFileResponse ? (string) file_get_contents($response->getFile()->getPathname()) : $this->lastBody();
    }
}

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
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Document\PageDocument;
use OpenStudio\CmsBundle\Page\Document\PageDocumentRepository;
use OpenStudio\CmsBundle\Page\Document\PageDocumentStorage;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTagRows;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\User\InMemoryUser;
use TheliaCMS\Tests\Contract\Admin\LinkedPagesScreenContract;
use TheliaCMS\Tests\Contract\Admin\PageDocumentScreenContract;
use TheliaCMS\Tests\Contract\Admin\PageScreenContract;

/**
 * The page screens on a Symfony application, in the minimal layout of the bundle: the contracts of the list, the
 * settings, the bin, the bulk actions, the documents and the drawers of the pages behind a number, and what is this
 * host's own (the sign-in, the editor, the customer, the upload field and the picker, the links to screens it does not serve).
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

    public function testTheLinksToTheScreensOfOtherLotsAreLeftOut(): void
    {
        $id = $this->pageWriter()->saveDraft(null, 'fr_FR', new \OpenStudio\CmsBundle\Page\Admin\PageDraft(title: 'Sans éditeur de contenu'));

        $list = $this->openScreen('/admin/cms/pages');
        $edit = $this->openScreen(\sprintf('/admin/cms/pages/%d', $id));

        self::assertSame(0, $list->filterXPath('//a[contains(@href, "/content")]')->count(), 'No link to the content editor, which this host does not serve yet.');
        self::assertSame(0, $edit->filterXPath('//a[contains(@href, "/content")]')->count());
        self::assertSame(0, $list->filterXPath('//a[starts-with(@aria-label, "Edit the content of")]')->count(), 'No button of a row leads to the content editor.');
        self::assertSame(1, $edit->filterXPath('//script[contains(@src, "media-picker")]')->count(), 'The script of the media picker: its screens are served.');
        self::assertSame(0, $list->filterXPath('//*[@data-testid="cms-native-content-notice"]')->count(), 'No notice of native contents: this host has none.');
    }

    public function testThePagesEntryIsInTheNavigationAndActiveOnTheScreen(): void
    {
        $links = $this->openScreen('/admin/cms/pages')->filterXPath('//*[@data-testid="bo-nav-cms"]//a');

        $paths = $links->each(static fn (Crawler $link): string => (string) parse_url((string) $link->attr('href'), \PHP_URL_PATH));
        self::assertContains('/admin/cms/pages', $paths);
        $position = (int) array_search('/admin/cms/pages', $paths, true);
        self::assertStringContainsString('active', (string) $links->eq($position)->attr('class'));
    }

    public function testTheWarningsOnPagesOnlineNameThePagesWithoutALinkToTheContentEditor(): void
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
            self::assertSame(0, $warning->filterXPath('.//a[contains(@href, "/content")]')->count(), 'No link to the content editor, which this host does not serve.');
        }
    }

    protected function signInAsViewerOfPages(): void
    {
        $this->client->loginUser(new InMemoryUser('viewer', 'viewer', [CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::View))]), 'main');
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
        foreach (['cms_setting', 'cms_page_document_i18n', 'cms_page_document', DbalPageRows::TEXTS, DbalPageRows::TABLE, DbalPageTagRows::TABLE, 'cms_address'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}

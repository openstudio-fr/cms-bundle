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

namespace OpenStudio\CmsBundle\Tests\Contract\Admin;

use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Document\PageDocument;
use OpenStudio\CmsBundle\Page\Document\PageDocumentRefusal;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The documents tab of the page screen, requested over HTTP through the whole kernel: the files added (by a form and by
 * the script), described in a language, ordered and deleted, and what is refused. Same pattern as `PageScreenContract`.
 */
trait PageDocumentScreenContract
{
    private const string DOCUMENT_PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    abstract protected function openScreen(string $url): Crawler;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    /**
     * A post that carries files, as the form of the tab and its script send them.
     *
     * @param array<string, mixed>  $parameters
     * @param list<UploadedFile>    $files
     * @param array<string, string> $server
     */
    abstract protected function sendFiles(string $url, array $parameters, array $files, array $server): int;

    abstract protected function followTheRedirect(): Crawler;

    abstract protected function lastLocation(): string;

    abstract protected function lastBody(): string;

    abstract protected function signInAsViewerOfPages(): void;

    abstract protected function pageWriter(): CmsPageWriter;

    /** @return list<PageDocument> the documents of the page in the language, in their order */
    abstract protected function documentsOf(int $pageId, string $locale): array;

    abstract protected function locale(): string;

    /** The text of the catalogue in the language the screens speak. */
    abstract protected function say(string $message, array $parameters = []): string;

    /** Update on the pages (and their publication) without the right to delete them. */
    abstract protected function signInAsEditorOfPagesWhoMayNotDelete(): void;

    /** The file a document holds is taken away by the storage of the files of the host, the row stays. */
    abstract protected function deleteTheFileOf(PageDocument $document): void;

    /** @return array{string, string} two locales the site offers, the one the screen opens in first */
    abstract protected function twoLocales(): array;

    /** Whether the file a document holds is on the disk of the host. */
    abstract protected function documentFileExists(PageDocument $document): bool;

    public function testTheTabListsTheDocumentsOfThePageAndTheFormToAddMore(): void
    {
        $id = $this->documentedPage('Documents tab');
        $empty = $this->openScreen($this->documentsScreen($id));

        self::assertSame(1, $empty->filterXPath('//*[@data-testid="cms-page-documents-empty"]')->count());
        self::assertSame(1, $empty->filterXPath('//input[@name="files[]"][@multiple]')->count(), 'Several files at once.');

        $this->addFiles($id, [$this->documentFile('Fiche technique.pdf', self::DOCUMENT_PDF), $this->documentFile('Notes.txt', "Notes\n")]);
        $list = $this->openScreen($this->documentsScreen($id));
        $documents = $this->documentsOf($id, $this->locale());

        self::assertCount(2, $documents);
        self::assertSame(2, $list->filterXPath('//*[@data-testid="cms-page-documents-list"]/li')->count());
        self::assertSame('Fiche technique', trim($list->filterXPath(\sprintf('//*[@data-testid="cms-page-document-title-%d"]', $documents[0]->id))->text('')));
        self::assertSame('PDF', trim($list->filterXPath(\sprintf('//*[@data-testid="cms-page-document-extension-%d"]', $documents[0]->id))->text('')));
        self::assertSame('2', trim($list->filterXPath('//*[@data-testid="cms-page-tab-documents-count"]')->text('')));
    }

    public function testAFileIsAddedAndTheRefusedOneIsSaidWithoutCostingTheOther(): void
    {
        $id = $this->documentedPage('Documents add');

        $this->addFiles($id, [$this->documentFile('Tarifs.pdf', self::DOCUMENT_PDF), $this->documentFile('page.html', '<html><script>alert(1)</script></html>')]);

        self::assertStringEndsWith('#tab-documents', $this->lastLocation());
        self::assertSame(['Tarifs'], array_map(static fn (PageDocument $document): string => $document->title, $this->documentsOf($id, $this->locale())));
        self::assertStringContainsString('page.html', $this->openScreen($this->documentsScreen($id))->filterXPath('//body')->html(''), 'The refused file is named.');
    }

    public function testAFileAddedInAnotherLanguageComesBackToTheTabInThatLanguage(): void
    {
        [, $second] = $this->twoLocales();
        $id = $this->documentedPage('Documents language');
        $token = $this->documentScript($this->openScreen($this->documentsScreen($id)))['HTTP_X_CSRF_TOKEN'];

        self::assertSame(302, $this->sendFiles($this->documentsUrl($id).'?edit_locale='.$second, ['_token' => $token], [$this->documentFile('Fiche.pdf', self::DOCUMENT_PDF)], $this->sameSite()));

        self::assertStringContainsString('edit_locale='.$second, $this->lastLocation());
        self::assertStringEndsWith('#tab-documents', $this->lastLocation());
    }

    public function testTheFormsOfTheTabCarryTheLanguageBeingEdited(): void
    {
        [, $second] = $this->twoLocales();
        $id = $this->documentedPage('Documents forms');
        $this->addFiles($id, [$this->documentFile('A.pdf', self::DOCUMENT_PDF), $this->documentFile('B.pdf', self::DOCUMENT_PDF)]);

        $screen = $this->openScreen(\sprintf('%s?edit_locale=%s', $this->documentsScreen($id), $second));

        $actions = $screen->filterXPath('//form[contains(@action, "/documents")]')->each(static fn (Crawler $form): string => (string) $form->attr('action'));

        foreach (['/documents?', '/documents/order', '/delete', '/documents/'] as $needle) {
            self::assertNotSame([], array_filter($actions, static fn (string $action): bool => str_contains($action, $needle)), 'The tab has a form for '.$needle);
        }

        foreach ($actions as $action) {
            self::assertStringContainsString('edit_locale='.$second, $action, 'Every form of the tab keeps the language: '.$action);
        }
    }

    public function testTheScriptIsAnsweredInJsonFileByFile(): void
    {
        $id = $this->documentedPage('Documents json');
        $server = $this->documentScript($this->openScreen($this->documentsScreen($id)));

        self::assertSame(200, $this->sendFiles($this->documentsUrl($id), [], [$this->documentFile('Notes.txt', "Notes\n")], $server));
        $answer = json_decode($this->lastBody(), true);
        self::assertSame('Notes.txt', $answer['stored'][0]['name']);
        self::assertSame([], $answer['refused']);

        self::assertSame(200, $this->sendFiles($this->documentsUrl($id), [], [$this->documentFile('virus.exe', 'MZ')], $server));
        $answer = json_decode($this->lastBody(), true);
        self::assertSame([], $answer['stored']);
        self::assertSame('virus.exe', $answer['refused'][0]['name']);
        self::assertNotSame('', $answer['refused'][0]['reason'], 'The script says why.');

        self::assertSame(422, $this->sendFiles($this->documentsUrl($id), [], [], $server), 'Nothing sent is not a success.');
    }

    public function testTheTextsAreWrittenInTheLanguageBeingEdited(): void
    {
        [$first, $second] = $this->twoLocales();
        $id = $this->documentedPage('Documents texts');
        $this->addFiles($id, [$this->documentFile('Fiche.pdf', self::DOCUMENT_PDF)]);
        $documentId = $this->documentsOf($id, $first)[0]->id;
        $token = $this->documentScript($this->openScreen($this->documentsScreen($id)))['HTTP_X_CSRF_TOKEN'];
        $url = fn (string $locale): string => \sprintf('%s/%d?edit_locale=%s', $this->documentsUrl($id), $documentId, $locale);

        self::assertSame(302, $this->sendRequest('POST', $url($first), ['_token' => $token, 'title' => '  Fiche produit  ', 'description' => 'À jour'], $this->sameSite()));
        self::assertStringContainsString('edit_locale='.$first, $this->lastLocation(), 'The editor comes back in the language being edited.');
        self::assertSame('Fiche produit', $this->documentsOf($id, $first)[0]->title, 'Trimmed.');
        self::assertSame('Fiche', $this->documentsOf($id, $second)[0]->title, 'The other language keeps the name of the file.');

        $this->sendRequest('POST', $url($second), ['_token' => $token, 'title' => 'Data sheet', 'description' => ''], $this->sameSite());
        self::assertSame('Data sheet', $this->documentsOf($id, $second)[0]->title);
        self::assertSame('Fiche produit', $this->documentsOf($id, $first)[0]->title);

        $this->sendRequest('POST', $url($first), ['_token' => $token, 'title' => '', 'description' => ''], $this->sameSite());
        self::assertSame('Fiche', $this->documentsOf($id, $first)[0]->title, 'Emptied: the file is named after its original name again.');

        $this->sendRequest('POST', $url($first), ['_token' => $token, 'title' => str_repeat('é', 256), 'description' => ''], $this->sameSite());
        self::assertSame('Fiche', $this->documentsOf($id, $first)[0]->title, 'A title longer than the column is refused, not cut.');
    }

    public function testTheDocumentsAreReorderedAndAnArrowCarriesTheOrderItGives(): void
    {
        $id = $this->documentedPage('Documents order');
        $this->addFiles($id, [$this->documentFile('A.pdf', self::DOCUMENT_PDF), $this->documentFile('B.pdf', self::DOCUMENT_PDF), $this->documentFile('C.pdf', self::DOCUMENT_PDF)]);
        $ids = $this->documentIds($id);
        $screen = $this->openScreen($this->documentsScreen($id));
        $server = $this->documentScript($screen);

        $down = $screen->filterXPath(\sprintf('//*[@data-testid="cms-page-document-down-%d"]', $ids[0]));
        self::assertSame(1, $down->count());
        $form = $screen->filterXPath(\sprintf('//form[.//*[@data-testid="cms-page-document-down-%d"]]', $ids[0]))->first()->form();
        self::assertSame([$ids[1], $ids[0], $ids[2]], array_map('intval', $form->getPhpValues()['documents']));

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame([$ids[1], $ids[0], $ids[2]], $this->documentIds($id));

        $this->sendRequest('POST', $this->documentsUrl($id).'/order', ['documents' => [$ids[2]]], $server);
        self::assertSame($ids[2], $this->documentIds($id)[0], 'A partial list puts those first.');

        $other = $this->documentedPage('Documents order other');
        $this->addFiles($other, [$this->documentFile('Z.pdf', self::DOCUMENT_PDF)]);
        $foreign = $this->documentIds($other)[0];
        $before = $this->documentIds($id);

        self::assertSame(400, $this->sendRequest('POST', $this->documentsUrl($id).'/order', ['documents' => [$foreign, ...$before]], $server));
        self::assertSame($before, $this->documentIds($id), 'A document of another page is refused, the order stays.');
    }

    public function testADocumentIsDeletedWithItsFileAndOnlyThroughItsOwnPage(): void
    {
        $id = $this->documentedPage('Documents delete');
        $other = $this->documentedPage('Documents delete other');
        $this->addFiles($id, [$this->documentFile('Mine.pdf', self::DOCUMENT_PDF)]);
        $this->addFiles($other, [$this->documentFile('Theirs.pdf', self::DOCUMENT_PDF)]);
        $mine = $this->documentsOf($id, $this->locale())[0];
        $theirs = $this->documentsOf($other, $this->locale())[0];
        $server = $this->documentScript($this->openScreen($this->documentsScreen($id)));

        self::assertTrue($this->documentFileExists($mine));
        self::assertSame(404, $this->sendRequest('POST', \sprintf('%s/%d/delete', $this->documentsUrl($id), $theirs->id), [], $server), 'The address names the page and the document.');
        self::assertCount(1, $this->documentsOf($other, $this->locale()));

        self::assertSame(1, $this->openScreen($this->documentsScreen($id))->filterXPath(\sprintf('//*[@data-testid="cms-page-document-delete-dialog-%d"]', $mine->id))->count(), 'The deletion is asked in a dialog of the screen.');
        self::assertSame(302, $this->sendRequest('POST', \sprintf('%s/%d/delete', $this->documentsUrl($id), $mine->id), [], $server));
        self::assertSame([], $this->documentsOf($id, $this->locale()));
        self::assertFalse($this->documentFileExists($mine));
    }

    public function testAnUnknownPageAnswers404(): void
    {
        $server = $this->documentScript($this->openScreen($this->documentsScreen($this->documentedPage('Documents 404'))));

        self::assertSame(404, $this->sendFiles($this->documentsUrl(999999999), [], [$this->documentFile('A.pdf', self::DOCUMENT_PDF)], $server));
        self::assertSame(404, $this->sendRequest('POST', $this->documentsUrl(999999999).'/order', ['documents' => []], $server));
    }

    public function testEveryActionIsRefusedWithoutTheTokenOfTheScreens(): void
    {
        $id = $this->documentedPage('Documents token');
        $this->addFiles($id, [$this->documentFile('A.pdf', self::DOCUMENT_PDF)]);
        $document = $this->documentsOf($id, $this->locale())[0];
        $server = $this->sameSite();

        self::assertSame(403, $this->sendFiles($this->documentsUrl($id), [], [$this->documentFile('B.pdf', self::DOCUMENT_PDF)], $server));
        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d', $this->documentsUrl($id), $document->id), ['title' => 'X'], $server));
        self::assertSame(403, $this->sendRequest('POST', $this->documentsUrl($id).'/order', ['documents' => [$document->id]], $server));
        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d/delete', $this->documentsUrl($id), $document->id), [], $server));

        self::assertCount(1, $this->documentsOf($id, $this->locale()));
    }

    public function testSeeingThePagesIsNotTheRightToChangeTheirDocuments(): void
    {
        $id = $this->documentedPage('Documents rights');
        $this->addFiles($id, [$this->documentFile('A.pdf', self::DOCUMENT_PDF)]);
        $document = $this->documentsOf($id, $this->locale())[0];
        $this->signInAsViewerOfPages();

        $screen = $this->openScreen($this->documentsScreen($id));
        self::assertSame(0, $screen->filterXPath('//*[starts-with(@data-testid, "cms-page-document-delete-open-")]')->count(), 'No button to delete for who may not.');
        $server = $this->documentScript($screen);

        self::assertSame(403, $this->sendFiles($this->documentsUrl($id), [], [$this->documentFile('B.pdf', self::DOCUMENT_PDF)], $server));
        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d/delete', $this->documentsUrl($id), $document->id), [], $server));
        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d', $this->documentsUrl($id), $document->id), ['title' => 'Changed'], $server));
        self::assertSame(403, $this->sendRequest('POST', $this->documentsUrl($id).'/order', ['documents' => [$document->id]], $server));
        self::assertCount(1, $this->documentsOf($id, $this->locale()));
        self::assertNotSame('Changed', $this->documentsOf($id, $this->locale())[0]->title);
    }

    public function testTheRightsOfThePageGovernTheTab(): void
    {
        $id = $this->documentedPage('Documents rights of the tab');
        $this->addFiles($id, [$this->documentFile('Droits.pdf', self::DOCUMENT_PDF)]);
        $document = $this->documentsOf($id, $this->locale())[0];
        $forms = '//input[@name="files[]"] | //*[starts-with(@data-testid, "cms-page-document-delete-open-")] | //input[@name="documents[]"]';

        $this->signInAsViewerOfPages();
        $screen = $this->openScreen($this->documentsScreen($id));
        $server = $this->documentScript($screen);
        self::assertSame(1, $screen->filterXPath(\sprintf('//*[@data-testid="cms-page-document-%d"]', $document->id))->count(), 'Reading is allowed.');
        self::assertSame(0, $screen->filterXPath($forms)->count(), 'No form for what the account cannot do.');
        self::assertSame(403, $this->sendFiles($this->documentsUrl($id), [], [$this->documentFile('Lecteur.pdf', self::DOCUMENT_PDF)], $server));
        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d', $this->documentsUrl($id), $document->id), ['title' => 'Lecteur'], $server));
        self::assertSame(403, $this->sendRequest('POST', $this->documentsUrl($id).'/order', ['documents' => [$document->id]], $server));
        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d/delete', $this->documentsUrl($id), $document->id), [], $server));
        self::assertCount(1, $this->documentsOf($id, $this->locale()));

        $this->signInAsEditorOfPagesWhoMayNotDelete();
        $screen = $this->openScreen($this->documentsScreen($id));
        $server = $this->documentScript($screen);
        self::assertSame(1, $screen->filterXPath('//input[@name="files[]"]')->count(), 'Updating the pages adds documents.');
        self::assertSame(0, $screen->filterXPath('//*[starts-with(@data-testid, "cms-page-document-delete-open-")]')->count(), 'Updating is not deleting: no button.');

        $this->addFiles($id, [$this->documentFile('Ajout.pdf', self::DOCUMENT_PDF)]);
        self::assertCount(2, $this->documentsOf($id, $this->locale()), 'The editor who may not delete still adds.');

        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d/delete', $this->documentsUrl($id), $document->id), [], $server), 'And cannot remove.');
        self::assertCount(2, $this->documentsOf($id, $this->locale()));
        self::assertTrue($this->documentFileExists($document), 'The file stays with its row.');
    }

    public function testAFileThePhpLimitCutIsRefusedAsTooLargeAndNoDocumentIsMade(): void
    {
        $id = $this->documentedPage('Documents too large');
        $server = $this->documentScript($this->openScreen($this->documentsScreen($id)));
        $tooLarge = $this->say(PageDocumentRefusal::TooLarge->message());

        self::assertSame(200, $this->sendFiles($this->documentsUrl($id), [], [$this->cutFile('Lourd.pdf')], $server));
        $answer = json_decode($this->lastBody(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([], $answer['stored']);
        self::assertSame('Lourd.pdf', $answer['refused'][0]['name']);
        self::assertSame($tooLarge, $answer['refused'][0]['reason'], 'The script says the file is too large.');
        self::assertNotSame($this->say(PageDocumentRefusal::Failed->message()), $answer['refused'][0]['reason'], 'Not the refusal of a file that did not arrive whole.');

        $this->addFiles($id, [$this->cutFile('Lourd.pdf')]);
        $body = $this->openScreen($this->documentsScreen($id))->filterXPath('//body')->html('');
        self::assertStringContainsString('Lourd.pdf', $body, 'The form names the refused file.');
        self::assertStringContainsString($tooLarge, $body, 'And says why.');

        self::assertSame([], $this->documentsOf($id, $this->locale()), 'A file PHP cut makes no document.');
    }

    public function testARowWhoseFileIsGoneAnswersNotFoundWhenItIsDownloaded(): void
    {
        $id = $this->documentedPage('Documents lost file');
        $this->addFiles($id, [$this->documentFile('Perdu.pdf', self::DOCUMENT_PDF)]);
        $document = $this->documentsOf($id, $this->locale())[0];
        $address = \sprintf('/cms/documents/%d/%s', $document->id, $document->file);

        self::assertSame(200, $this->sendRequest('GET', $address), 'The file is served while it is there.');

        $this->deleteTheFileOf($document);

        self::assertFalse($this->documentFileExists($document));
        self::assertSame(404, $this->sendRequest('GET', $address), 'The row stays, its file is gone: not found, not an error.');
        self::assertCount(1, $this->documentsOf($id, $this->locale()), 'The row was not the one asked to go.');
    }

    private function cutFile(string $name): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cms-page-document-');

        return new UploadedFile($path, $name, null, \UPLOAD_ERR_INI_SIZE, true);
    }

    private function documentedPage(string $title): int
    {
        return $this->pageWriter()->saveDraft(null, $this->locale(), new PageDraft(title: $title));
    }

    private function documentsScreen(int $id): string
    {
        return \sprintf('/admin/cms/pages/%d', $id);
    }

    private function documentsUrl(int $id): string
    {
        return \sprintf('/admin/cms/pages/%d/documents', $id);
    }

    /** @return list<int> */
    private function documentIds(int $pageId): array
    {
        return array_map(static fn (PageDocument $document): int => $document->id, $this->documentsOf($pageId, $this->locale()));
    }

    /** @param list<UploadedFile> $files */
    private function addFiles(int $id, array $files): void
    {
        $server = $this->documentScript($this->openScreen($this->documentsScreen($id)));
        unset($server['HTTP_X_REQUESTED_WITH']);
        $token = $server['HTTP_X_CSRF_TOKEN'];

        $this->sendFiles($this->documentsUrl($id), ['_token' => $token], $files, $this->sameSite());
    }

    /** @return array<string, string> */
    private function sameSite(): array
    {
        return ['HTTP_SEC_FETCH_SITE' => 'same-origin'];
    }

    /**
     * What the script of the tab adds to a request, with the token the layout gives it.
     *
     * @return array<string, string>
     */
    private function documentScript(Crawler $screen): array
    {
        $meta = $screen->filterXPath('//meta[@name="bo-token"]');
        self::assertSame(1, $meta->count(), 'The layout renders no token for the scripts.');

        return ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_CSRF_TOKEN' => (string) $meta->attr('content')];
    }

    private function documentFile(string $name, string $content): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cms-page-document-');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, \UPLOAD_ERR_OK, true);
    }
}

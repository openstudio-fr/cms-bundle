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

namespace OpenStudio\CmsBundle\Tests\Contract\ImportExport;

use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchives;
use OpenStudio\CmsBundle\ImportExport\ExportFormat;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The import / export screen, requested over HTTP: the export of the site, the check of a file, its import, who may do
 * which, and the file that waits between the two steps. Played outside any transaction of the suite: the check of a file
 * takes back what it writes.
 */
trait SiteTransferScreenContract
{
    use TransfersASite;

    private const string TRANSFER = '/admin/cms/transfer';

    /** @var list<string> */
    private array $temporaryFiles = [];

    abstract protected function openScreen(string $url): Crawler;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    /**
     * @param array<string, mixed>        $parameters
     * @param array<string, UploadedFile> $files
     */
    abstract protected function sendFiles(string $url, array $parameters, array $files): int;

    abstract protected function followTheRedirect(): Crawler;

    abstract protected function lastLocation(): string;

    abstract protected function lastHeader(string $name): string;

    abstract protected function lastBody(): string;

    /**
     * Signs in another administrator, who holds these rights and no other.
     *
     * @param array<string, list<AccessLevel>> $rights
     */
    abstract protected function signInWithRights(array $rights): void;

    /** The next screens are read in French, by the same administrator. */
    abstract protected function readInFrench(): void;

    abstract protected function beginActivityLog(): void;

    /** @return list<array{action: string, message: string, resource: string}> */
    abstract protected function activityLogged(): array;

    /** Where the files wait. */
    abstract protected function transferDirectory(): string;

    #[Before]
    #[After]
    protected function emptyTheTransfers(): void
    {
        foreach ([...$this->waitingFiles(), ...$this->temporaryFiles] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        $this->temporaryFiles = [];
    }

    public function testAFileIsCheckedThenImported(): void
    {
        $this->beginActivityLog();
        $this->check($this->jsonFile(['pages' => [$this->pageOfAFile('Page envoyée', '<p>Bonjour</p>')], 'menus' => [], 'forms' => []]));

        $checked = $this->followTheRedirect();
        self::assertSame(1, $checked->filterXPath('//*[@data-testid="cms-transfer-stage-checked"]')->count());
        self::assertSame(['1', '0', '0'], $this->countsOf($checked, 'pages'));
        self::assertSame(0, $this->pagesNamed('Page envoyée'), 'The check writes nothing.');
        self::assertSame([], $this->activityLogged());
        self::assertCount(2, $this->waitingFiles());

        $form = $checked->filterXPath('//form[@data-testid="cms-transfer-import-form"]');
        self::assertNull($form->attr('onsubmit'), 'Nothing here is overwritten: nothing to confirm.');
        self::assertSame(302, $this->sendRequest('POST', (string) $form->attr('action'), ['_token' => $this->tokenOf($form)]));

        $done = $this->followTheRedirect();
        self::assertSame(['1', '0', '0'], $this->countsOf($done, 'pages'));
        self::assertSame(0, $done->filterXPath('//*[@data-testid="cms-transfer-stage-checked" or @data-testid="cms-transfer-import-form"]')->count());
        self::assertSame(1, $this->pagesNamed('Page envoyée'));
        self::assertSame([['action' => 'IMPORT', 'message' => 'CMS site imported from "site.json" (no option)', 'resource' => CmsResources::TRANSFER]], $this->activityLogged());
        self::assertSame(['json'], array_map(static fn (string $path): string => pathinfo($path, \PATHINFO_EXTENSION), $this->waitingFiles()), 'The file is gone, its report stays.');

        // A second click on the same button.
        self::assertSame(302, $this->sendRequest('POST', (string) $form->attr('action'), ['_token' => $this->tokenOf($form)]));
        self::assertSame(['1', '0', '0'], $this->countsOf($this->followTheRedirect(), 'pages'));
        self::assertSame(1, $this->pagesNamed('Page envoyée'));
        self::assertCount(1, $this->activityLogged());
    }

    public function testTheImportAppliesTheOptionsOfTheCheckAndAsksToConfirmWhatItOverwrites(): void
    {
        $this->import(['pages' => [$this->pageOfAFile('Page remplacée', '<p>Avant</p>', '<p>Avant</p>')]]);
        $file = fn (): UploadedFile => $this->jsonFile(['pages' => [$this->pageOfAFile('Page remplacée', '<p>Après</p>', '<p>Après</p>')]]);
        $this->beginActivityLog();

        $this->check($file());
        self::assertSame(['0', '0', '1'], $this->countsOf($this->followTheRedirect(), 'pages'), 'Left alone unless asked.');

        $this->check($file(), ['replace' => '1', 'with_settings' => '1', 'allow_custom_code' => '1']);
        $checked = $this->followTheRedirect();
        self::assertSame(['0', '1', '0'], $this->countsOf($checked, 'pages'));
        self::assertCount(2, $this->waitingFiles(), 'The file sent before is dropped.');
        $form = $checked->filterXPath('//form[@data-testid="cms-transfer-import-form"]');
        self::assertMatchesRegularExpression('/confirm\(.*1/', (string) $form->attr('onsubmit'));
        self::assertStringContainsString('Avant', (string) $this->contentOf('Page remplacée')['published_html']);

        self::assertSame(302, $this->sendRequest('POST', (string) $form->attr('action'), ['_token' => $this->tokenOf($form)]));
        self::assertStringContainsString('Après', (string) $this->contentOf('Page remplacée')['published_html']);
        self::assertSame('CMS site imported from "site.json" (replace, with settings, custom code allowed)', $this->activityLogged()[0]['message']);
    }

    public function testAnExportedArchiveComesBackThroughTheScreen(): void
    {
        $this->writtenPage('Page exportée');
        $this->beginActivityLog();

        self::assertSame(200, $this->sendRequest('GET', self::TRANSFER.'/export?files=1'));
        self::assertStringContainsString('site-'.date('Y-m-d').'.zip', $this->lastHeader('Content-Disposition'));
        self::assertStringContainsString('no-store', $this->lastHeader('Cache-Control'));
        $archive = $this->temporaryFile($this->lastBody());
        self::assertTrue(SiteArchives::isArchive($archive));
        self::assertSame([], $this->waitingFiles(), 'The export does not stay on the server.');
        self::assertSame('EXPORT', $this->activityLogged()[0]['action']);

        $this->check(new UploadedFile($archive, 'site.zip', 'application/zip', null, true));
        $everyPage = (string) $this->rowsOfTheSite('SELECT COUNT(*) AS pages FROM cms_page')[0]['pages'];
        self::assertSame(['0', '0', $everyPage], $this->countsOf($this->followTheRedirect(), 'pages'));
    }

    public function testTheExportWithoutTheFilesIsTheJson(): void
    {
        $this->writtenPage('Page en JSON');

        self::assertSame(200, $this->sendRequest('GET', self::TRANSFER.'/export'));

        self::assertStringContainsString('site-'.date('Y-m-d').'.json', $this->lastHeader('Content-Disposition'));
        $document = json_decode($this->lastBody(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(ExportFormat::NAME, $document['format']);
        self::assertCount(1, array_filter($document['pages'], fn (array $page): bool => 'Page en JSON' === ($page['translations'][$this->localeOfTheSite()]['title'] ?? null)));
    }

    public function testAFileThatCannotBeImportedIsRefusedAndNotKept(): void
    {
        $files = [
            'format' => $this->uploaded('{"format": "something-else"}'),
            'not JSON' => $this->uploaded('Bonjour'),
            'not a ZIP' => $this->uploaded("PK\x03\x04 broken"),
            'fails halfway' => $this->jsonFile(['pages' => [$this->pageOfAFile('Page avant la panne', '<p>Bonjour</p>'), $this->pageThatFails()]]),
        ];

        foreach ($files as $case => $file) {
            $this->check($file);
            self::assertStringEndsWith(self::TRANSFER, (string) parse_url($this->lastLocation(), \PHP_URL_PATH), $case);
            self::assertSame(1, $this->followTheRedirect()->filterXPath('//main//*[@role="alert"]')->count(), $case);
            self::assertSame([], $this->waitingFiles(), $case);
        }

        self::assertSame(0, $this->pagesNamed('Page avant la panne'));
    }

    public function testTheReportAndTheRefusalsAreInTheLanguageOfWhoReadsThem(): void
    {
        $page = $this->pageOfAFile('Page à lire', '<p>Bonjour</p><iframe src="https://example.com"></iframe>');
        $this->check($this->jsonFile(['pages' => [$page], 'blocks' => [['code' => 'a']]]));
        $location = $this->lastLocation();
        $locale = (string) array_key_first($page['translations']);

        $english = $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-transfer-warnings"]')->text();
        self::assertStringContainsString('This file holds 1 block(s), which this version of the module no longer has: they were left out.', $english);
        self::assertStringContainsString('The draft of page "Page à lire" in '.$locale.' was filtered: it held markup a page may not publish, among which 1 element(s) of custom code', $english);

        // The same report, written down while the screen was in English.
        $this->readInFrench();
        $french = $this->openScreen((string) parse_url($location, \PHP_URL_PATH))->filterXPath('//*[@data-testid="cms-transfer-warnings"]')->text();
        self::assertStringContainsString('Ce fichier contient 1 bloc(s), que cette version du module n’a plus : ils ont été laissés de côté.', $french);
        self::assertStringContainsString('Le brouillon de la page « Page à lire » en '.$locale.' : contenu filtré', $french);
        self::assertStringNotContainsString('left out', $french);

        foreach ([
            'Ce fichier n’est pas un export du CMS : il déclare le format « something-else ».' => '{"format": "something-else"}',
            'Ce fichier n’est pas un JSON valide : ' => 'Bonjour',
            'Ce fichier n’est pas un ZIP lisible.' => "PK\x03\x04 broken",
        ] as $sentence => $content) {
            $this->check($this->uploaded($content));
            self::assertStringContainsString($sentence, $this->followTheRedirect()->filterXPath('//main//*[@role="alert"]')->text());
        }
    }

    public function testNoFileOrOneTooLargeIsSaidSo(): void
    {
        $token = $this->tokenOf($this->openScreen(self::TRANSFER)->filterXPath('//form[@data-testid="cms-transfer-check-form"]'));

        self::assertSame(302, $this->sendRequest('POST', self::TRANSFER.'/check', ['_token' => $token]));
        self::assertSame(1, $this->followTheRedirect()->filterXPath('//main//*[@role="alert"]')->count());

        $path = $this->temporaryFile('');
        self::assertSame(302, $this->sendFiles(self::TRANSFER.'/check', ['_token' => $token], ['file' => new UploadedFile($path, 'site.zip', null, \UPLOAD_ERR_INI_SIZE)]));
        self::assertStringContainsString('openstudio_cms:import', $this->followTheRedirect()->filterXPath('//main//*[@role="alert"]')->text());

        // Over `post_max_size`, PHP hands over an empty request: no file, and no token either.
        $ceiling = ini_parse_quantity((string) \ini_get('post_max_size'));
        self::assertGreaterThan(0, $ceiling);
        self::assertSame(302, $this->sendRequest('POST', self::TRANSFER.'/check', [], ['CONTENT_LENGTH' => (string) ($ceiling + 1), 'HTTP_SEC_FETCH_SITE' => 'same-origin']));
        self::assertStringContainsString('openstudio_cms:import', $this->followTheRedirect()->filterXPath('//main//*[@role="alert"]')->text());

        self::assertSame(403, $this->sendRequest('POST', self::TRANSFER.'/check', [], ['CONTENT_LENGTH' => '10', 'HTTP_SEC_FETCH_SITE' => 'same-origin']), 'An ordinary request without the token stays refused.');
    }

    public function testSomeoneElseDoesNotFindTheFile(): void
    {
        $this->check($this->jsonFile(['pages' => [$this->pageOfAFile('Page d’une autre', '<p>Bonjour</p>')]]));
        $address = (string) parse_url($this->lastLocation(), \PHP_URL_PATH);

        $this->signInWithRights([CmsResources::TRANSFER => [AccessLevel::View, AccessLevel::Update]]);
        self::assertSame(302, $this->sendRequest('GET', $address));
        self::assertStringEndsWith(self::TRANSFER, (string) parse_url($this->lastLocation(), \PHP_URL_PATH));
        $token = $this->tokenOf($this->followTheRedirect()->filterXPath('//form[@data-testid="cms-transfer-check-form"]'));

        self::assertSame(302, $this->sendRequest('POST', $address.'/import', ['_token' => $token]));
        self::assertSame(0, $this->pagesNamed('Page d’une autre'));
        self::assertCount(2, $this->waitingFiles());
    }

    public function testAFileWaitsForAnHour(): void
    {
        $this->check($this->jsonFile(['pages' => []]));
        $address = $this->lastLocation();

        foreach ($this->waitingFiles() as $path) {
            touch($path, time() - 3601);
        }

        self::assertSame(302, $this->sendRequest('GET', $address));
        self::assertSame([], $this->waitingFiles());
    }

    public function testEachRightOpensItsPartOfTheScreen(): void
    {
        $this->signInWithRights([CmsResources::TRANSFER => [AccessLevel::View, AccessLevel::Update]]);
        $screen = $this->openScreen(self::TRANSFER);
        $token = $this->tokenOf($screen->filterXPath('//form[@data-testid="cms-transfer-check-form"]'));
        self::assertSame(1, $screen->filterXPath('//a[@data-testid="bo-nav-cms-transfer"]')->count());
        self::assertSame(1, $screen->filterXPath('//input[@name="replace"]')->count());
        self::assertSame(0, $screen->filterXPath('//input[@name="allow_custom_code"]')->count(), 'The custom code asks for its own right.');
        self::assertSame(403, $this->sendFiles(self::TRANSFER.'/check', ['_token' => $token, 'allow_custom_code' => '1'], ['file' => $this->jsonFile(['pages' => []])]));

        $this->signInWithRights([CmsResources::TRANSFER => [AccessLevel::View]]);
        $screen = $this->openScreen(self::TRANSFER);
        self::assertSame(1, $screen->filterXPath('//form[@data-testid="cms-transfer-export-form"]')->count());
        self::assertSame(0, $screen->filterXPath('//form[@data-testid="cms-transfer-check-form"]')->count());
        $token = (string) $screen->filterXPath('//meta[@name="bo-token"]')->attr('content');
        self::assertSame(403, $this->sendFiles(self::TRANSFER.'/check', ['_token' => $token], ['file' => $this->jsonFile(['pages' => []])]));
        self::assertSame([], $this->waitingFiles());

        $this->signInWithRights([CmsResources::SETTINGS => [AccessLevel::View]]);
        self::assertSame(0, $this->openScreen('/admin/cms/settings')->filterXPath('//a[@data-testid="bo-nav-cms-transfer"]')->count());

        foreach ([self::TRANSFER, self::TRANSFER.'/export'] as $address) {
            self::assertSame(403, $this->sendRequest('GET', $address), $address);
        }
    }

    /**
     * Sends the file through the form of the screen, as the administrator signed in.
     *
     * @param array<string, string> $options
     */
    private function check(UploadedFile $file, array $options = []): void
    {
        $form = $this->openScreen(self::TRANSFER)->filterXPath('//form[@data-testid="cms-transfer-check-form"]');

        self::assertSame(302, $this->sendFiles((string) $form->attr('action'), ['_token' => $this->tokenOf($form), ...$options], ['file' => $file]));
    }

    private function tokenOf(Crawler $form): string
    {
        return (string) $form->filterXPath('//input[@name="_token"]')->attr('value');
    }

    /**
     * @return list<string> added, replaced, left alone
     */
    private function countsOf(Crawler $screen, string $kind): array
    {
        return $screen->filterXPath(\sprintf('//*[@data-testid="cms-transfer-counts"]//tr[@data-kind="%s"]/td', $kind))->each(static fn (Crawler $cell): string => trim($cell->text()));
    }

    private function pagesNamed(string $title): int
    {
        return \count($this->rowsOfTheSite(\sprintf("SELECT id FROM cms_page_i18n WHERE title = '%s'", $title)));
    }

    /**
     * @return list<string>
     */
    private function waitingFiles(): array
    {
        return array_values(array_filter(glob($this->transferDirectory().'/*') ?: [], is_file(...)));
    }

    /**
     * @param array<string, mixed> $sections
     */
    private function jsonFile(array $sections): UploadedFile
    {
        return $this->uploaded(json_encode([
            'format' => ExportFormat::NAME,
            'version' => ExportFormat::VERSION,
            'module_version' => '2.3.1',
            'locales' => [$this->localeOfTheSite()],
            ...$sections,
        ], \JSON_THROW_ON_ERROR));
    }

    private function uploaded(string $content): UploadedFile
    {
        return new UploadedFile($this->temporaryFile($content), 'site.json', 'application/json', null, true);
    }

    private function temporaryFile(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cms-transfer-');
        file_put_contents($path, $content);
        $this->temporaryFiles[] = $path;

        return $path;
    }
}

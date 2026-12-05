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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Symfony\Media\DbalIconNameRows;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaLibrary;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaTags;
use OpenStudio\CmsBundle\Symfony\Media\DbalVideoConversionRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\User\InMemoryUser;
use OpenStudio\CmsBundle\Tests\Contract\Admin\MediaScreenContract;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;

/**
 * The media screens on a Symfony application, in the minimal layout of the bundle: the contract of the screens, and what
 * is this host's own: the sign-in, who may see them, the navigation entry, no catalogue item that uses an image, a video
 * converted after the response, the page form that now offers the upload and the picker.
 */
final class MediaScreenTest extends WebTestCase
{
    use MediaScreenContract;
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

    public function testTheNavigationOfTheHostOffersTheMediaBetweenTheFormsAndTheComponents(): void
    {
        $links = $this->openScreen(self::LIST)->filterXPath('//*[@data-testid="bo-nav-cms"]//a');
        $paths = $links->each(static fn (Crawler $link): string => (string) parse_url((string) $link->attr('href'), \PHP_URL_PATH));

        self::assertContains(self::LIST, $paths, 'The entry of the navigation.');
        $order = array_values(array_filter($paths, static fn (string $path): bool => str_starts_with($path, '/admin/cms')));
        self::assertSame(array_search('/admin/cms/forms', $order, true) + 1, array_search(self::LIST, $order, true), 'After the forms.');
        self::assertSame(array_search(self::LIST, $order, true) + 1, array_search('/admin/cms/components', $order, true), 'Before the components.');
        self::assertSame(1, $this->lastScreen()->filterXPath('//*[@data-testid="bo-nav-cms"]//a[contains(concat(" ", normalize-space(@class), " "), " active ")]')->count());
        self::assertSame(self::LIST, (string) parse_url((string) $this->lastScreen()->filterXPath('//*[@data-testid="bo-nav-cms"]//a[contains(concat(" ", normalize-space(@class), " "), " active ")]')->attr('href'), \PHP_URL_PATH), 'The screen lights its own entry.');
    }

    public function testNoCatalogueItemUsesAnImageAndTheSheetHasNoLinkToTheContentOfOne(): void
    {
        $image = $this->add(MediaFiles::raster('jpeg', name: 'no-catalogue.jpg'));

        $sheet = $this->openScreen(self::LIST.'/'.$image);

        self::assertSame(0, $sheet->filterXPath('//*[@data-testid="cms-media-item-usage"]')->count(), 'A Symfony host has no catalogue: no item uses an image.');
        self::assertStringNotContainsString('/admin/cms/catalogue/', $this->lastBody());
    }

    public function testAnItemOfTheCatalogueIsNamedWithoutALinkWhereTheHostHasNoContentEditorForIt(): void
    {
        $twig = $this->service('twig');
        self::assertInstanceOf(\Twig\Environment::class, $twig);

        $html = $twig->render('@OpenStudioCms/backOffice/default-twig/media/_item_usage.html.twig', [
            'usage' => ['type' => 'product', 'id' => 7, 'title' => 'Un fauteuil', 'locales' => ['fr_FR']],
            'edit_locale' => 'fr_FR',
        ]);

        self::assertStringContainsString('Un fauteuil', $html);
        self::assertStringNotContainsString('href=', $html, 'The content editor of an item is not served here: the name is not a link.');
    }

    public function testAPhoneVideoIsStoredAsSentAndConvertedAfterTheResponse(): void
    {
        $ffmpeg = trim((string) shell_exec('command -v ffmpeg 2>/dev/null'));

        if ('' === $ffmpeg) {
            self::markTestSkipped('ffmpeg is not installed: no conversion runs.');
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'cms-phone-');
        exec(escapeshellarg($ffmpeg).' -loglevel error -y -f lavfi -i testsrc=duration=1:size=160x120:rate=10 -pix_fmt yuv420p -f mov '.escapeshellarg($path).' 2>&1', $output, $code);
        self::assertSame(0, $code, implode("\n", $output));

        $answer = $this->upload([new UploadedFile($path, 'phone.mov', 'video/quicktime', null, true)]);

        self::assertTrue($answer['stored'][0]['video']);
        $id = (int) $answer['stored'][0]['id'];
        self::assertSame(200, $this->sendRequest('GET', self::LIST.'/picker?kind=video', [], $this->xhr()));
        $item = json_decode($this->lastBody(), true, flags: \JSON_THROW_ON_ERROR)['items'][0];
        self::assertSame($id, $item['id']);
        self::assertSame('ready', $item['conversion'], 'The conversion ran after the response, in the process that served it.');
        self::assertGreaterThan(0, $this->openScreen(self::LIST.'/'.$id)->filterXPath('//video')->count(), 'The sheet plays the converted file.');
    }

    public function testThePageFormNowOffersTheUploadAndThePicker(): void
    {
        $page = $this->givenAPageUsing(0, 'Form page');

        $form = $this->openScreen('/admin/cms/pages/'.$page);

        self::assertStringContainsString('/admin/cms/media/picker', $this->lastBody(), 'The picker is served: the page form carries its address.');
        self::assertGreaterThan(0, $form->filterXPath('//*[@data-cms-image-upload]')->count(), 'The editor offers the upload.');
        self::assertSame('/admin/cms/media/picker', parse_url((string) $form->filterXPath('//*[@data-cms-image-picker]')->first()->attr('data-cms-image-picker'), \PHP_URL_PATH));
        self::assertStringStartsWith('/admin/cms/media', (string) $form->filterXPath('//*[@data-cms-image-upload]')->first()->attr('data-cms-image-upload'), 'The upload goes to the media screen.');
    }

    public function testAnAnonymousVisitorIsSentToTheSignIn(): void
    {
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', self::LIST, [], [], ['HTTP_ACCEPT' => 'text/html']);

        self::assertResponseRedirects('/login?_target_path='.self::LIST);
    }

    public function testAnAccountOfTheHostThatIsNoAdministratorOfTheCmsIsRefused(): void
    {
        $this->client->loginUser(new InMemoryUser('customer', 'customer', ['ROLE_USER']), 'main');

        $this->client->request('GET', self::LIST);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', self::LIST.'/picker');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnEditorHasTheMediaAndAViewerOfThePagesHasNot(): void
    {
        $this->client->loginUser(new InMemoryUser('editor', 'editor', ['ROLE_CMS_EDITOR']), 'main');
        self::assertSame(200, $this->sendRequest('GET', self::LIST));

        $this->client->loginUser(new InMemoryUser('viewer', 'viewer', ['ROLE_CMS_PAGE_VIEW']), 'main');
        self::assertSame(403, $this->sendRequest('GET', self::LIST));
    }

    protected function sendFiles(string $url, array $parameters, array $files, array $server = []): int
    {
        $this->client->request('POST', $url, $parameters, $files, [] === $server ? ['HTTP_SEC_FETCH_SITE' => 'same-origin'] : $server);

        return $this->client->getResponse()->getStatusCode();
    }

    protected function lastStatus(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    protected function lastContentType(): string
    {
        return (string) $this->client->getResponse()->headers->get('Content-Type');
    }

    protected function signInAsViewerOfTheMedia(): void
    {
        $this->client->loginUser(new InMemoryUser('viewer-media', 'viewer', ['ROLE_CMS_MEDIA_VIEW']), 'main');
    }

    protected function setConversion(int $videoId, string $status): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO '.DbalVideoConversionRows::TABLE.' (library_image_id, status, created_at, updated_at) VALUES (?, ?, NOW(), NOW())'
            .' ON DUPLICATE KEY UPDATE status = VALUES(status), failure = NULL, detail = NULL',
            [$videoId, $status],
        );
    }

    protected function givenAPageUsing(int $imageId, string $title): int
    {
        $writer = $this->service('test.'.CmsPageWriter::class);
        self::assertInstanceOf(CmsPageWriter::class, $writer);
        $id = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: $title));

        if ($imageId > 0) {
            $writer->saveContent($id, 'fr_FR', Document::richText(\sprintf('<img src="/image-library/%d/full/800,600/0/default.jpg" alt="">', $imageId)));
        }

        return $id;
    }

    private function clean(): void
    {
        foreach (['cms_setting', DbalPageRows::TEXTS, DbalPageRows::TABLE, DbalVideoConversionRows::TABLE, DbalIconNameRows::TABLE, DbalMediaTags::LINK_TABLE, DbalMediaLibrary::TEXT_TABLE, DbalMediaLibrary::TABLE, DbalMediaTags::TABLE] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}

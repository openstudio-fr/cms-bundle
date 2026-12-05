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
use OpenStudio\CmsBundle\Tests\Contract\Http\AdminAssetsContract;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The scripts and stylesheets of the screens on a Symfony application: the route of the bundle serves the files of
 * `assets/`, only those, with their type, and keeps them a year (the version is in the query of the address).
 */
final class AdminAssetsTest extends WebTestCase
{
    use AdminAssetsContract;

    private const string SOURCE = __DIR__.'/../../../templates/backOffice/default-twig/assets/';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testAFileIsServedWithItsTypeItsBytesAndALongLifetime(): void
    {
        foreach (['linked-pages.js' => 'text/javascript', 'cms-admin.css' => 'text/css', 'documentation/pages-list.en_US.png' => 'image/png'] as $path => $type) {
            $this->client->request('GET', '/cms/admin-assets/'.$path);

            self::assertResponseIsSuccessful($path);
            $response = $this->client->getResponse();
            self::assertStringStartsWith($type, (string) $response->headers->get('Content-Type'), $path);
            self::assertSame(file_get_contents(self::SOURCE.$path), $this->bytes(), $path);
            self::assertStringContainsString('public', (string) $response->headers->get('Cache-Control'), $path);
            self::assertStringContainsString('max-age=31536000', (string) $response->headers->get('Cache-Control'), $path);
        }
    }

    public function testTheAddressAsTheTemplatesAskForItIsTheOneTheRouteServes(): void
    {
        $url = $this->adminAssets()->url('assets/linked-pages.js');

        self::assertSame('/cms/admin-assets/linked-pages.js', $url);
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
    }

    public function testNoRightIsAskedToLoadAFile(): void
    {
        $this->client->request('GET', '/cms/admin-assets/cms-admin.css');

        self::assertResponseIsSuccessful('Nobody is signed in.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedPaths(): iterable
    {
        yield 'a way up' => ['/cms/admin-assets/../content-editor.js'];
        yield 'a way up, encoded' => ['/cms/admin-assets/%2e%2e/%2e%2e/templates/default-theme/base.html.twig'];
        yield 'a way up in a folder' => ['/cms/admin-assets/documentation/../../pages/list.html.twig'];
        yield 'a file that is not there' => ['/cms/admin-assets/missing.js'];
        yield 'a type that is not served' => ['/cms/admin-assets/documentation'];
        yield 'a template' => ['/cms/admin-assets/linked-pages.html.twig'];
        yield 'a dotfile' => ['/cms/admin-assets/.hidden.js'];
        yield 'a dotfolder' => ['/cms/admin-assets/.git/config.js'];
        yield 'a backslash' => ['/cms/admin-assets/..%5Ccontent-editor.js'];
        yield 'an unknown extension' => ['/cms/admin-assets/linked-pages.js.map'];
    }

    #[DataProvider('refusedPaths')]
    public function testWhatIsNotAFileOfTheFolderAnswers404(string $path): void
    {
        $this->client->request('GET', $path);

        self::assertResponseStatusCodeSame(404, $path);
    }

    public function testADotfileOfTheFolderIsNotServed(): void
    {
        $this->withFile('.hidden-6a.js', 'secret();', function (): void {
            $this->client->request('GET', '/cms/admin-assets/.hidden-6a.js');

            self::assertResponseStatusCodeSame(404);
        });
    }

    public function testAFileOfAnExtensionOutsideTheListIsNotServed(): void
    {
        $this->withFile('note-6a.txt', 'a note', function (): void {
            $this->client->request('GET', '/cms/admin-assets/note-6a.txt');

            self::assertResponseStatusCodeSame(404);
        });
    }

    public function testALinkLeadingOutsideTheFolderIsNotFollowed(): void
    {
        $link = self::SOURCE.'link-6a.js';
        symlink(self::SOURCE.'../pages/list.html.twig', $link);

        try {
            $this->client->request('GET', '/cms/admin-assets/link-6a.js');

            self::assertResponseStatusCodeSame(404);
        } finally {
            unlink($link);
        }
    }

    protected function adminAssets(): AdminAssets
    {
        $requests = self::getContainer()->get(RequestStack::class);
        \assert($requests instanceof RequestStack);
        $requests->push(Request::create('/'));
        $assets = self::getContainer()->get('test.'.AdminAssets::class);
        \assert($assets instanceof AdminAssets);

        return $assets;
    }

    private function withFile(string $name, string $content, callable $test): void
    {
        file_put_contents(self::SOURCE.$name, $content);

        try {
            $test();
        } finally {
            unlink(self::SOURCE.$name);
        }
    }

    private function bytes(): string
    {
        $response = $this->client->getResponse();

        return $response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? (string) file_get_contents($response->getFile()->getPathname()) : (string) $response->getContent();
    }
}

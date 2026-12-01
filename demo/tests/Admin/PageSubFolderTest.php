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

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * A site served under a sub-folder of its host (`/sub`), by a host that does not tell the address of its site: the
 * links the page screens and the public page print are under that folder, and at the root of the host they are not.
 */
final class PageSubFolderTest extends WebTestCase
{
    private const array UNDER_SUB = ['SCRIPT_NAME' => '/sub/index.php', 'SCRIPT_FILENAME' => '/sub/index.php'];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        // The application is told no address for its site: the container is built for it.
        putenv('DEMO_SITE_URL=none');
        $_SERVER['DEMO_SITE_URL'] = $_ENV['DEMO_SITE_URL'] = 'none';
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_CMS_ADMIN']), 'main');
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        putenv('DEMO_SITE_URL');
        unset($_SERVER['DEMO_SITE_URL'], $_ENV['DEMO_SITE_URL']);
        self::ensureKernelShutdown();

        parent::tearDown();
    }

    public function testThePreviewLinkOfTheEditScreenIsUnderTheSubFolder(): void
    {
        $id = $this->publishedPage('Atelier de poterie');

        $atTheRoot = $this->previewHref($id, []);
        $underSub = $this->previewHref($id, self::UNDER_SUB, '/sub');

        self::assertMatchesRegularExpression('#^http://localhost/[a-z0-9/-]+$#', $atTheRoot, 'At the root of the host: the address of the page on the host.');
        self::assertSame('http://localhost/sub/'.substr($atTheRoot, \strlen('http://localhost/')), $underSub, 'Under /sub: the same address, under the folder.');
    }

    public function testThePublicLinkOfTheListIsUnderTheSubFolder(): void
    {
        $id = $this->publishedPage('Atelier de poterie');

        $this->client->request('GET', '/sub/admin/cms/pages', [], [], self::UNDER_SUB);

        self::assertResponseIsSuccessful();
        $href = (string) $this->client->getCrawler()->filterXPath(\sprintf('//*[@data-testid="cms-page-address-link-%d"]', $id))->attr('href');
        self::assertStringStartsWith('http://localhost/sub/', $href);
    }

    public function testTheHomePageNamesItsLanguagesUnderTheSubFolder(): void
    {
        $id = $this->publishedPage('Accueil');
        $writer = self::getContainer()->get('test.'.CmsPageWriter::class);
        self::assertInstanceOf(CmsPageWriter::class, $writer);
        $writer->setAsHome($id);

        $this->client->request('GET', '/sub/', [], [], self::UNDER_SUB);

        self::assertResponseIsSuccessful();
        $body = (string) $this->client->getResponse()->getContent();
        self::assertGreaterThan(0, preg_match_all('#<link rel="alternate" hreflang="[^"]+" href="([^"]+)"#', $body, $alternates), 'The head names the languages of the home page.');

        foreach ($alternates[1] as $alternate) {
            self::assertSame('http://localhost/sub/', $alternate, 'The home page of a language is the root of the site, not of the host.');
        }
    }

    /**
     * @param array<string, string> $server
     */
    private function previewHref(int $id, array $server, string $prefix = ''): string
    {
        $this->client->request('GET', $prefix.'/admin/cms/pages/'.$id, [], [], $server);
        self::assertResponseIsSuccessful();

        return (string) $this->client->getCrawler()->filterXPath('//*[@data-testid="cms-page-preview-btn"]')->attr('href');
    }

    private function publishedPage(string $title): int
    {
        $writer = self::getContainer()->get('test.'.CmsPageWriter::class);
        self::assertInstanceOf(CmsPageWriter::class, $writer);
        $id = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: $title));
        $writer->saveContent($id, 'fr_FR', Document::richText('<h1>'.$title.'</h1><p>Écrite pour le test.</p>'));
        $writer->publish($id, 'fr_FR');

        return $id;
    }

    private function clean(): void
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        foreach (['cms_setting', 'cms_page_document_i18n', 'cms_page_document', 'cms_page_i18n', 'cms_page', 'cms_address'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
    }
}

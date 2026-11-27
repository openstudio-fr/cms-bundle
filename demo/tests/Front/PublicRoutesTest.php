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

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageDocuments;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Each route the bundle imports answers on a Symfony application, as it does on Thelia (same names and
 * paths, one source: the attributes of the controllers of the core).
 */
final class PublicRoutesTest extends WebTestCase
{
    private const string MEDIA = '/openstudio-cms-demo/media';

    protected function tearDown(): void
    {
        putenv('DEMO_SITE_ICON');
        unset($_SERVER['DEMO_SITE_ICON'], $_ENV['DEMO_SITE_ICON']);

        parent::tearDown();
    }

    public function testTheThreeStylesheetsAreServedAsCss(): void
    {
        $client = self::createClient();

        foreach (['/cms/blocks.css', '/cms/site-components.css', '/cms/site-styles.css'] as $path) {
            $client->request('GET', $path);

            self::assertResponseStatusCodeSame(200, $path);
            self::assertStringStartsWith('text/css', (string) $client->getResponse()->headers->get('Content-Type'), $path);
        }
    }

    public function testTheScriptOfTheEmbeddedVideosIsServedAndKeptForAYear(): void
    {
        $client = self::createClient();
        $client->request('GET', '/cms/embed.js');

        self::assertResponseStatusCodeSame(200);
        self::assertStringStartsWith('text/javascript', (string) $client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('max-age=31536000', (string) $client->getResponse()->headers->get('Cache-Control'));
        self::assertStringContainsString('immutable', (string) $client->getResponse()->headers->get('Cache-Control'));
    }

    public function testAFontOfTheSiteIsServedAndAnotherIsNotFound(): void
    {
        $directory = sys_get_temp_dir().self::MEDIA.'/fonts';
        @mkdir($directory, 0o777, true);
        file_put_contents($directory.'/present.woff2', 'wOF2 not a font');
        $client = self::createClient();

        $client->request('GET', '/cms/fonts/present.woff2');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('font/woff2', $client->getResponse()->headers->get('Content-Type'));

        $client->request('GET', '/cms/fonts/absent.woff2');
        self::assertResponseStatusCodeSame(404);

        unlink($directory.'/present.woff2');
        rmdir($directory);
    }

    public function testTheDocumentOfALivePageIsServedAndNotTheOneOfAPageInTheBin(): void
    {
        $client = self::createClient();
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM '.DbalPageDocuments::TABLE);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0]);
        $live = (int) $connection->lastInsertId();
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'deleted_at' => '2026-01-02 10:00:00']);
        $binned = (int) $connection->lastInsertId();

        $documents = self::getContainer()->get('test.'.PageDocuments::class);
        self::assertInstanceOf(PageDocuments::class, $documents);
        $directory = sys_get_temp_dir().self::MEDIA.'/page-documents';
        @mkdir($directory, 0o777, true);
        $file = 'rapport-'.bin2hex(random_bytes(4)).'.pdf';
        $other = 'bilan-'.bin2hex(random_bytes(4)).'.pdf';
        file_put_contents($directory.'/'.$file, '%PDF-1.4 test');
        file_put_contents($directory.'/'.$other, '%PDF-1.4 test');
        $liveDocument = $documents->add($live, $file, 'rapport.pdf', 'application/pdf', 13, 0);
        $binnedDocument = $documents->add($binned, $other, 'bilan.pdf', 'application/pdf', 13, 0);

        $client->request('GET', '/cms/documents/'.$liveDocument.'/'.$file);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('application/pdf', $client->getResponse()->headers->get('Content-Type'));

        $client->request('GET', '/cms/documents/'.$binnedDocument.'/'.$other);
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/cms/documents/'.$liveDocument.'/autre-12345678.pdf');
        self::assertResponseStatusCodeSame(404);

        array_map(unlink(...), glob($directory.'/*') ?: []);
        rmdir($directory);
    }

    public function testTheIconIsServedWhenOneIsConfiguredAndNotFoundOtherwise(): void
    {
        $client = self::createClient();
        $client->request('GET', '/site-icon');
        self::assertResponseStatusCodeSame(404);

        $icon = sys_get_temp_dir().'/openstudio-cms-demo/icon.png';
        file_put_contents($icon, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', true));
        putenv('DEMO_SITE_ICON='.$icon);
        $_SERVER['DEMO_SITE_ICON'] = $icon;
        $_ENV['DEMO_SITE_ICON'] = $icon;

        $client->request('GET', '/site-icon');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('image/png', $client->getResponse()->headers->get('Content-Type'));

        unlink($icon);
    }

    public function testAPolicyReportIsAcceptedAsOnThelia(): void
    {
        $client = self::createClient();

        $client->request('POST', '/cms/csp-report', [], [], ['CONTENT_TYPE' => 'application/csp-report'], '{"csp-report":{"violated-directive":"img-src","blocked-uri":"https://x.example/a.png","document-uri":"https://demo.example/"}}');
        self::assertResponseStatusCodeSame(204);
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));

        $client->request('GET', '/cms/csp-report');
        self::assertResponseStatusCodeSame(405, 'POST only.');
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

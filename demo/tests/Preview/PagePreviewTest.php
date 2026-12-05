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

namespace App\Tests\Preview;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Consent\ConsentSettings;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicyMode;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicySettings;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Preview\PreviewLink;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Preview\PagePreviewContract;

final class PagePreviewTest extends WebTestCase
{
    use PagePreviewContract;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    protected function writer(): CmsPageWriter
    {
        return $this->service('test.'.CmsPageWriter::class);
    }

    protected function previewLinks(): PreviewLink
    {
        return $this->service('test.'.PreviewLink::class);
    }

    protected function fetchPreview(string $address): array
    {
        $this->client->request('GET', (string) parse_url($address, \PHP_URL_PATH).(null === ($query = parse_url($address, \PHP_URL_QUERY)) ? '' : '?'.$query));
        $response = $this->client->getResponse();
        $headers = [];

        foreach ($response->headers->all() as $name => $values) {
            $headers[strtolower($name)] = implode(', ', array_map('strval', $values));
        }

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getContent(), 'headers' => $headers];
    }

    protected function enforceTheContentSecurityPolicy(ContentSecurityPolicyMode $mode): void
    {
        $store = $this->service('test.'.SettingStore::class);
        self::assertInstanceOf(SettingStore::class, $store);

        (new ContentSecurityPolicySettings($store, new ConsentSettings($store)))->save($mode, '');
    }

    protected function browseAsAnonymous(): void
    {
        // The client of this test never signed in; no cookie either, so no session.
        $this->client->getCookieJar()->clear();
    }

    protected function twoPageLocales(): array
    {
        return ['fr_FR', 'en_US'];
    }

    private function clean(): void
    {
        $connection = $this->service('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        foreach (['cms_setting', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
    }

    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertIsObject($service);

        return $service;
    }
}

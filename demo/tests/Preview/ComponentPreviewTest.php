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

use App\Tests\Admin\ScreenHost;
use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Consent\ConsentSettings;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicyMode;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicySettings;
use OpenStudio\CmsBundle\Preview\ComponentPreviewLink;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Content\DbalComponentRows;
use OpenStudio\CmsBundle\Symfony\Generation\DbalGenerationLedger;
use OpenStudio\CmsBundle\Symfony\Settings\DbalSettingStore;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Preview\ComponentPreviewContract;

require_once __DIR__.'/../../../Tests/Unit/Content/Site/PriceTable.php';

/**
 * The signed frame of a component on a Symfony application: the contract of the frame, the same as on Thelia. The
 * administrator of the host is signed in; a test that needs no session clears the cookies of the browser.
 */
final class ComponentPreviewTest extends WebTestCase
{
    use ComponentPreviewContract;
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

    protected function fetchPreview(string $method, string $address, array $parameters = []): array
    {
        $this->client->request($method, (string) parse_url($address, \PHP_URL_PATH).(null === ($query = parse_url($address, \PHP_URL_QUERY)) ? '' : '?'.$query), $parameters, [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        $response = $this->client->getResponse();
        $headers = [];

        foreach ($response->headers->all() as $name => $values) {
            $headers[strtolower($name)] = implode(', ', array_map('strval', $values));
        }

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getContent(), 'headers' => $headers];
    }

    protected function controlValues(string $component): array
    {
        $form = $this->openScreen('/admin/cms/components/'.$component)->filterXPath('//form[@id="cms-component-controls"]');
        self::assertSame(1, $form->count(), 'The page of '.$component.' has its controls.');

        return $form->form()->getPhpValues();
    }

    protected function componentPreviewLink(): ComponentPreviewLink
    {
        return $this->testService(ComponentPreviewLink::class);
    }

    protected function siteComponents(): SiteComponentRepository
    {
        return $this->testService(SiteComponentRepository::class);
    }

    protected function sectionCatalog(): SectionCatalog
    {
        return $this->testService(SectionCatalog::class);
    }

    protected function generationLedger(): GenerationLedger
    {
        return $this->testService(GenerationLedger::class);
    }

    protected function enforceTheContentSecurityPolicy(ContentSecurityPolicyMode $mode): void
    {
        $store = $this->testService(SettingStore::class);

        (new ContentSecurityPolicySettings($store, new ConsentSettings($store)))->save($mode, '');
    }

    protected function browseAsAnonymous(): void
    {
        $this->client->getCookieJar()->clear();
    }

    protected function twoPreviewLocales(): array
    {
        return ['fr_FR', 'en_US'];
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
        $connection = $this->service('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        foreach ([DbalSettingStore::TABLE, DbalComponentRows::TABLE, DbalGenerationLedger::TABLE] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
    }
}

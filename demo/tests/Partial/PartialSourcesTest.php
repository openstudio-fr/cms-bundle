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

namespace App\Tests\Partial;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Form\Admin\CmsFormRepository;
use OpenStudio\CmsBundle\Form\Admin\CmsFormWriter;
use OpenStudio\CmsBundle\Media\Icon\IconNames;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuRepository;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuWriter;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Symfony\Form\DbalFormRows;
use OpenStudio\CmsBundle\Symfony\Media\DbalIconNameRows;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaLibrary;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaTags;
use OpenStudio\CmsBundle\Symfony\Menu\DbalMenuRows;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;
use OpenStudio\CmsBundle\Tests\Contract\Partial\PartialSourcesContract;

final class PartialSourcesTest extends WebTestCase
{
    use PartialSourcesContract;

    private KernelBrowser $client;

    private ?string $token = null;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_CMS_ADMIN']), 'main');
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    public function testTheFoldersAndTheCatalogueSourcesOfAShopAreNotRoutesOfThisHost(): void
    {
        $router = $this->service(RouterInterface::class);

        foreach (['folders', 'folders.search', 'products', 'categories', 'contents'] as $source) {
            try {
                $router->generate('admin.cms.partials.sources.'.$source);
                self::fail($source.' is a route of a shop.');
            } catch (RouteNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }

        foreach (['menus', 'forms', 'icons', 'pages'] as $source) {
            self::assertSame('/admin/cms/partials/sources/'.$source, $router->generate('admin.cms.partials.sources.'.$source), $source);
        }

        self::assertSame('/admin/cms/partials/render', $router->generate('admin.cms.partials.render'));
    }

    public function testTheThemeIconsOfTheHostAreTheOnesItsThemeFolderDraws(): void
    {
        $this->client->request('GET', '/admin/cms/partials/sources/icons', [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame([], array_values(array_filter(
            json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR),
            static fn (array $row): bool => 'theme' !== $row['group'] && 'cms' !== $row['group'],
        )));
    }

    protected function menuWriter(): CmsMenuWriter
    {
        return $this->service('test.'.CmsMenuWriter::class);
    }

    protected function formWriter(): CmsFormWriter
    {
        return $this->service('test.'.CmsFormWriter::class);
    }

    protected function menuRepository(): CmsMenuRepository
    {
        return $this->service('test.'.CmsMenuRepository::class);
    }

    protected function formRepository(): CmsFormRepository
    {
        return $this->service('test.'.CmsFormRepository::class);
    }

    protected function storeLibraryIcon(string $name): void
    {
        $path = sys_get_temp_dir().'/'.$name.'-'.bin2hex(random_bytes(6)).'.svg';
        file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 2 2"><path d="M0 0h1v1z"/></svg>');

        $record = $this->service('test.'.MediaLibrary::class)->store(new File($path), $name.'.svg', $this->twoPageLocales()[0]);
        $this->service('test.'.IconNames::class)->assign($record->id, $name);
    }

    protected function ask(string $method, string $url, ?array $payload = null, bool $withToken = true): array
    {
        $server = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin'];

        if (null !== $payload) {
            $server['CONTENT_TYPE'] = 'application/json';

            if ($withToken) {
                $server['HTTP_X_CSRF_TOKEN'] = $this->token();
            }
        }

        $this->client->request($method, $url, [], [], $server, null === $payload ? null : json_encode($payload, \JSON_THROW_ON_ERROR));
        $response = $this->client->getResponse();

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getContent(), 'type' => $response->headers->get('Content-Type')];
    }

    protected function browseAsAnonymous(): void
    {
        $this->client->getCookieJar()->clear();
    }

    protected function signInHoldingNothing(): void
    {
        $this->client->loginUser(new InMemoryUser('customer', 'customer', ['ROLE_USER']), 'main');
    }

    protected function signInHoldingOnlyTheView(string $resource): void
    {
        $name = [CmsResources::PAGE => 'viewer', CmsResources::MENU => 'viewer-menus', CmsResources::FORM => 'viewer-forms', CmsResources::SETTINGS => 'viewer-settings'][$resource] ?? throw new \LogicException('No user of the demonstration holds only '.$resource.'.');

        $this->client->loginUser(new InMemoryUser($name, 'viewer', [CmsAttributes::role(CmsAttributes::of($resource, AccessLevel::View))]), 'main');
    }

    protected function twoPageLocales(): array
    {
        return ['fr_FR', 'en_US'];
    }

    /** The token of the session, read once from a screen the administrator of the host opens. */
    private function token(): string
    {
        if (null === $this->token) {
            $screen = $this->client->request('GET', '/admin/cms/menus');
            $this->token = (string) $screen->filterXPath('//meta[@name="bo-token"]')->attr('content');
        }

        return $this->token;
    }

    private function clean(): void
    {
        $connection = $this->service('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        foreach ([DbalMenuRows::LABELS, DbalMenuRows::ENTRIES, DbalMenuRows::TITLES, DbalMenuRows::TABLE, DbalFormRows::TABLE, DbalIconNameRows::TABLE, DbalMediaTags::LINK_TABLE, DbalMediaLibrary::TEXT_TABLE, DbalMediaLibrary::TABLE] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }

        $this->service('test.'.MenuCache::class)->invalidate();
        $this->service('test.'.IconNames::class)->reset();
    }

    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertIsObject($service);

        return $service;
    }
}

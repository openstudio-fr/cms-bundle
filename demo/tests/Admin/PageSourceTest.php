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
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use OpenStudio\CmsBundle\Tests\Contract\Partial\PageSourcesContract;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The page source of the pickers on a Symfony application: the contract of the source, through the kernel and the guard of the
 * core. Before the page screens, the pickers of the settings and forms screens guarded the route and went without.
 */
final class PageSourceTest extends WebTestCase
{
    use PageSourcesContract;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TEXTS);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
        $connection->executeStatement('DELETE FROM cms_address');
        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_CMS_ADMIN']), 'main');
        $requests = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);
        $requests->push(Request::create('/admin/cms/pages'));
    }

    protected function writer(): CmsPageWriter
    {
        $writer = self::getContainer()->get('test.'.CmsPageWriter::class);
        self::assertInstanceOf(CmsPageWriter::class, $writer);

        return $writer;
    }

    protected function fetchPageSource(array $query): array
    {
        $this->client->request('GET', self::PAGE_SOURCE, $query, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin']);
        $response = $this->client->getResponse();

        return [
            'status' => $response->getStatusCode(),
            'body' => (string) $response->getContent(),
            'total' => $response->headers->get('X-Total-Count'),
            'type' => $response->headers->get('Content-Type'),
        ];
    }

    protected function signInHoldingNothing(): void
    {
        // Signed in to the application, with no right on the CMS.
        $this->client->loginUser(new InMemoryUser('customer', 'customer', ['ROLE_USER']), 'main');
    }

    protected function signInHoldingOnlyTheView(string $resource): void
    {
        // The users of the kernel of the demonstration: one right each, a user the provider does not know is signed out on the next request.
        $name = [CmsResources::PAGE => 'viewer', CmsResources::MENU => 'viewer-menus', CmsResources::FORM => 'viewer-forms', CmsResources::SETTINGS => 'viewer-settings'][$resource] ?? throw new \LogicException('No user of the demonstration holds only '.$resource.'.');

        $this->client->loginUser(new InMemoryUser($name, 'viewer', [CmsAttributes::role(CmsAttributes::of($resource, AccessLevel::View))]), 'main');
    }

    protected function translated(string $message, array $parameters, string $locale): string
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        return $translator->trans($message, $parameters, TranslationDomain::NAME, $locale);
    }

    protected function twoPageLocales(): array
    {
        return ['fr_FR', 'en_US'];
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

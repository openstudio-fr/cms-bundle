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

namespace App\Tests\Address;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A visitor on the address of a page: the listener of the bundle finds the
 * page before the routes of the application, and sends a former address to
 * the current one.
 */
final class PageAddressListenerTest extends WebTestCase
{
    public function testThePageIsServedOnItsAddressInItsLanguage(): void
    {
        $client = self::createClient();
        $this->clean();
        $this->aPage('atelier/a-propos', 'fr_FR');

        $client->request('GET', '/atelier/a-propos');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Page fr_FR', (string) $client->getResponse()->getContent());
        self::assertSame('fr_FR', $client->getRequest()->getLocale());
    }

    public function testAnAccentedAddressIsFoundAsTheBrowserEncodesIt(): void
    {
        $client = self::createClient();
        $this->clean();
        $this->aPage('café-crème.html', 'fr_FR');

        $client->request('GET', '/caf%C3%A9-cr%C3%A8me.html');

        self::assertStringContainsString('Page fr_FR', (string) $client->getResponse()->getContent());
    }

    public function testAFormerAddressAnswersWithARedirectionToTheCurrentOne(): void
    {
        $client = self::createClient();
        $this->clean();
        $id = $this->aPage('contact', 'fr_FR');
        $this->addresses()->write($id, 'fr_FR', 'écrire');

        $client->request('GET', '/contact');

        self::assertResponseStatusCodeSame(301);
        self::assertResponseRedirects('http://localhost/%C3%A9crire');
    }

    public function testAPathNoPageAnswersOnIsLeftToTheRouter(): void
    {
        $client = self::createClient();
        $this->clean();
        $this->aPage('contact', 'fr_FR');

        $client->request('GET', '/nulle-part');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/Contact');
        self::assertResponseStatusCodeSame(404, 'Byte for byte: no case folding.');

        $client->request('GET', '/login');
        self::assertResponseIsSuccessful();
    }

    /** A stored page, published and addressed in the language. */
    public function testAnAddressKeptWithItsTrailingSlashIsServedAsItIs(): void
    {
        $client = self::createClient();
        $this->clean();
        $this->aPage('ancienne/', 'fr_FR');

        $client->request('GET', '/ancienne/');

        self::assertResponseStatusCodeSame(200, 'The table holds that form: the site says it is its own.');
    }

    public function testATrailingSlashOnAnAddressUnderTheBackOfficeIsNotRedirected(): void
    {
        $client = self::createClient();
        $this->clean();
        $this->aPage('admin/rapport', 'fr_FR');

        $client->request('GET', '/admin/rapport/');

        self::assertResponseStatusCodeSame(404);
    }

    public function testATrailingSlashOnTheAddressOfAPageNobodyCanOpenIsNotRedirected(): void
    {
        $client = self::createClient();
        $this->clean();
        $id = $this->aPage('brouillon', 'fr_FR');
        self::getContainer()->get('doctrine.dbal.default_connection')->executeStatement('DELETE FROM '.DbalPageContentRows::TABLE.' WHERE page_id = '.$id);

        $client->request('GET', '/brouillon/');

        self::assertResponseStatusCodeSame(404, 'Redirecting to a 404 is worse than the 404.');
    }

    public function testTwoAddressesThatDifferByTheSlashAreTwoPages(): void
    {
        $client = self::createClient();
        $this->clean();
        $this->aPage('doublon', 'fr_FR');
        $this->aPage('doublon/', 'en_US');

        $client->request('GET', '/doublon/');

        self::assertResponseStatusCodeSame(200, 'The table holds the slash form: no redirection.');
        self::assertStringContainsString('Page en_US', (string) $client->getResponse()->getContent());
    }

    public function testTheRootIsLeftToTheRouterWithNoHomePageOrWithOneNobodyCanOpen(): void
    {
        $client = self::createClient();
        $this->clean();
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $connection->executeStatement('DELETE FROM cms_setting');

        $client->request('GET', '/');
        self::assertResponseStatusCodeSame(404, 'No home page is set.');
        self::assertFalse($client->getRequest()->attributes->has('_cms_page_id'), 'Left to the router: no page on the request.');

        $id = $this->aPage('brouillon', 'fr_FR');
        $connection->executeStatement('DELETE FROM '.DbalPageContentRows::TABLE.' WHERE page_id = '.$id);
        $store = self::getContainer()->get('test.'.\OpenStudio\CmsBundle\Settings\SettingStore::class);
        $store->set(\OpenStudio\CmsBundle\Settings\CmsSettings::HOME_PAGE, (string) $id);

        $client->request('GET', '/');
        self::assertResponseStatusCodeSame(404, 'The home page is a draft.');
        self::assertFalse($client->getRequest()->attributes->has('_cms_page_id'), 'Left to the router: no page on the request.');
        $connection->executeStatement('DELETE FROM cms_setting');
    }

    public function testAPageIsNamedByItsRouteAndItsLocaleOnTheRequest(): void
    {
        $client = self::createClient();
        $this->clean();
        $this->aPage('nommee', 'en_US');

        $client->request('GET', '/nommee');

        $request = $client->getRequest();
        self::assertSame('openstudio_cms_page', $request->attributes->get('_route'));
        self::assertSame('en_US', $request->attributes->get('_cms_locale'));
    }

    public function testARequestThatAlreadyHasItsControllerAndASubRequestAreLeftAlone(): void
    {
        $client = self::createClient();
        $this->clean();
        $this->aPage('occupee', 'fr_FR');

        $request = \Symfony\Component\HttpFoundation\Request::create('/occupee');
        $request->attributes->set('_controller', static fn (): \Symfony\Component\HttpFoundation\Response => new \Symfony\Component\HttpFoundation\Response('the application'));
        $response = self::$kernel?->handle($request);
        self::assertSame('the application', $response?->getContent());

        $sub = self::$kernel?->handle(\Symfony\Component\HttpFoundation\Request::create('/occupee'), \Symfony\Component\HttpKernel\HttpKernelInterface::SUB_REQUEST);
        self::assertSame(404, $sub?->getStatusCode(), 'The router answers a sub request: no page.');
        unset($client);
    }

    private function clean(): void
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(\Doctrine\DBAL\Connection::class, $connection);
        $connection->executeStatement('DELETE FROM '.DbalPageContentRows::TABLE);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TEXTS);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
        $connection->executeStatement('DELETE FROM cms_address');
    }

    private function aPage(string $address, string $locale): int
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(\Doctrine\DBAL\Connection::class, $connection);
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1]);
        $id = (int) $connection->lastInsertId();
        $connection->insert(DbalPageRows::TEXTS, ['id' => $id, 'locale' => $locale, 'title' => 'Page '.$locale]);
        $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $id, 'locale' => $locale, 'published_html' => '<p>Page '.$locale.'</p>', 'published_at' => '2026-01-02 10:00:00']);
        $this->addresses()->write($id, $locale, $address);

        return $id;
    }

    private function addresses(): PageAddresses
    {
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);

        return $addresses;
    }
}

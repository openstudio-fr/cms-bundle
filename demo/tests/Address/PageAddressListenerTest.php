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
        $this->addresses()->write(12, 'fr_FR', 'atelier/a-propos');

        $client->request('GET', '/atelier/a-propos');

        self::assertResponseIsSuccessful();
        self::assertSame('page 12 in fr_FR', $client->getResponse()->getContent());
        self::assertSame('fr_FR', $client->getRequest()->getLocale());
    }

    public function testAnAccentedAddressIsFoundAsTheBrowserEncodesIt(): void
    {
        $client = self::createClient();
        $this->addresses()->write(12, 'fr_FR', 'café-crème.html');

        $client->request('GET', '/caf%C3%A9-cr%C3%A8me.html');

        self::assertSame('page 12 in fr_FR', $client->getResponse()->getContent());
    }

    public function testAFormerAddressAnswersWithARedirectionToTheCurrentOne(): void
    {
        $client = self::createClient();
        $addresses = $this->addresses();
        $addresses->write(12, 'fr_FR', 'contact');
        $addresses->write(12, 'fr_FR', 'écrire');

        $client->request('GET', '/contact');

        self::assertResponseStatusCodeSame(301);
        self::assertResponseRedirects('http://localhost/%C3%A9crire');
    }

    public function testAPathNoPageAnswersOnIsLeftToTheRouter(): void
    {
        $client = self::createClient();
        $this->addresses()->write(12, 'fr_FR', 'contact');

        $client->request('GET', '/nulle-part');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/Contact');
        self::assertResponseStatusCodeSame(404, 'Byte for byte: no case folding.');

        $client->request('GET', '/login');
        self::assertResponseIsSuccessful();
    }

    private function addresses(): PageAddresses
    {
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);
        $addresses->removeOfAllPages();

        return $addresses;
    }
}

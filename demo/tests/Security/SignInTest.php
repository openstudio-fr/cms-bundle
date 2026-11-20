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

namespace App\Tests\Security;

use OpenStudio\CmsBundle\Security\AdministratorAccess;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The way back the core gives to the sign-in screen works with the firewall
 * of a Symfony application: signed in, the administrator lands on the screen
 * they asked for.
 */
final class SignInTest extends WebTestCase
{
    public function testTheAdministratorIsSentBackToTheScreenTheyAskedFor(): void
    {
        $client = self::createClient();
        $access = self::getContainer()->get('test.'.AdministratorAccess::class);
        self::assertInstanceOf(AdministratorAccess::class, $access);

        $client->request('GET', $access->signInUrl(Request::create('/admin/cms/pages?filter=draft')));
        self::assertResponseIsSuccessful();

        $client->submitForm('Sign in', ['_username' => 'editor', '_password' => 'editor']);

        self::assertResponseRedirects('/admin/cms/pages?filter=draft');
    }
}

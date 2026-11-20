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

namespace TheliaCMS\Tests\Unit\Security;

use OpenStudio\CmsBundle\Security\AdministratorAccess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use TheliaCMS\Tests\Contract\Security\AdministratorAccessContract;
use TheliaCMS\Tests\Support\InMemoryAdministratorAccess;

/**
 * The double the unit tests of the core sign in with holds to the contract of
 * the port, as the adapters do.
 */
final class InMemoryAdministratorAccessTest extends TestCase
{
    use AdministratorAccessContract;

    private InMemoryAdministratorAccess $access;

    private int $lastIdentifier = 0;

    protected function setUp(): void
    {
        $this->access = new InMemoryAdministratorAccess();
    }

    protected function access(): AdministratorAccess
    {
        return $this->access;
    }

    protected function signIn(array $grants): int
    {
        $this->access->signIn(++$this->lastIdentifier, $grants);

        return $this->lastIdentifier;
    }

    protected function signInAsEditor(): void
    {
        $this->signIn(InMemoryAdministratorAccess::editorGrants());
    }

    protected function signOut(): void
    {
        $this->access->signOut();
    }

    protected function genuineWrite(): Request
    {
        return Request::create('/admin/cms/pages/1', 'POST', ['_token' => InMemoryAdministratorAccess::TOKEN]);
    }
}

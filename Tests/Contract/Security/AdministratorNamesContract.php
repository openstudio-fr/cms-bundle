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

namespace OpenStudio\CmsBundle\Tests\Contract\Security;

use OpenStudio\CmsBundle\Security\AdministratorNames;

/**
 * The contract of the names of administrators, written once and run with each adapter and the double: an administrator
 * is called by what their host knows of them, and one nobody knows has no name.
 */
trait AdministratorNamesContract
{
    abstract protected function names(): AdministratorNames;

    /**
     * Creates an administrator the host knows by this login and these names, and says what the host then calls
     * them: the full name where the host keeps one, the login where it keeps none.
     *
     * @return array{id: int, name: string}
     */
    abstract protected function administratorCalled(string $login, string $firstName, string $lastName): array;

    public function testAnAdministratorIsCalledByWhatTheHostKnowsOfThem(): void
    {
        $administrator = $this->administratorCalled('contract-names-a-'.bin2hex(random_bytes(3)), 'Ada', 'Lovelace');

        self::assertSame($administrator['name'], $this->names()->displayName($administrator['id']));
    }

    public function testTwoAdministratorsAreNotMistakenForOneAnother(): void
    {
        $first = $this->administratorCalled('contract-names-b-'.bin2hex(random_bytes(3)), 'Grace', 'Hopper');
        $second = $this->administratorCalled('contract-names-c-'.bin2hex(random_bytes(3)), 'Alan', 'Turing');

        self::assertSame($second['name'], $this->names()->displayName($second['id']));
        self::assertSame($first['name'], $this->names()->displayName($first['id']));
        self::assertNotSame($first['name'], $second['name']);
    }

    public function testAnAdministratorWithNoNameIsCalledByTheirLogin(): void
    {
        $login = 'contract-names-'.bin2hex(random_bytes(4));
        $administrator = $this->administratorCalled($login, '', '');

        self::assertSame($login, $administrator['name']);
        self::assertSame($login, $this->names()->displayName($administrator['id']));
    }

    public function testNobodyHasNoName(): void
    {
        self::assertNull($this->names()->displayName(null));
        self::assertNull($this->names()->displayName(2_000_000_000));
    }
}

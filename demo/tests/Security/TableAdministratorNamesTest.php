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

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Security\AdministratorNames;
use OpenStudio\CmsBundle\Symfony\Security\AdministratorIdentifiers;
use OpenStudio\CmsBundle\Symfony\Security\TableAdministratorNames;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Security\AdministratorNamesContract;

/**
 * A Symfony host keeps no display name: an administrator is called by the identifier the bundle keeps for them, read
 * once per id.
 */
final class TableAdministratorNamesTest extends KernelTestCase
{
    use AdministratorNamesContract;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    protected function names(): AdministratorNames
    {
        $names = self::getContainer()->get('test.'.AdministratorNames::class);
        self::assertInstanceOf(TableAdministratorNames::class, $names);

        return $names;
    }

    protected function administratorCalled(string $login, string $firstName, string $lastName): array
    {
        return ['id' => $this->identifiers()->of($login), 'name' => $login];
    }

    public function testAnAdministratorIsReadOnceAndAnUnknownOneIsNotReadAgainEither(): void
    {
        $identifier = 'names-memo-'.bin2hex(random_bytes(3));
        $id = $this->identifiers()->of($identifier);
        $names = $this->names();

        self::assertSame($identifier, $names->displayName($id));
        self::assertNull($names->displayName(2_000_000_001));

        $this->connection()->executeStatement('DELETE FROM '.AdministratorIdentifiers::TABLE.' WHERE id = ?', [$id]);
        $this->connection()->executeStatement('INSERT INTO '.AdministratorIdentifiers::TABLE.' (id, user_identifier) VALUES (2000000001, ?)', ['late-'.$identifier]);

        try {
            self::assertSame($identifier, $names->displayName($id), 'Read again: a list of steps would cost a query per step.');
            self::assertNull($names->displayName(2_000_000_001), 'An id read as unknown is not read again.');
        } finally {
            $this->connection()->executeStatement('DELETE FROM '.AdministratorIdentifiers::TABLE.' WHERE id = 2000000001');
        }
    }

    private function identifiers(): AdministratorIdentifiers
    {
        $identifiers = self::getContainer()->get('test.'.AdministratorIdentifiers::class);
        self::assertInstanceOf(AdministratorIdentifiers::class, $identifiers);

        return $identifiers;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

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
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use OpenStudio\CmsBundle\Symfony\Security\AdministratorIdentifiers;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The table that gives each user of a Symfony application the integer the
 * product records as an author.
 */
final class AdministratorIdentifiersTest extends KernelTestCase
{
    public function testTheSchemaOfTheApplicationHoldsTheTable(): void
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $schema = (new SchemaTool($entityManager))->getSchemaFromMetadata([]);

        self::assertTrue($schema->hasTable(AdministratorIdentifiers::TABLE), 'doctrine:schema:update and the migrations see it.');
    }

    public function testAUserGetsANumberOnTheFirstAskAndKeepsIt(): void
    {
        $identifiers = new AdministratorIdentifiers($this->connection());
        $first = 'first-'.bin2hex(random_bytes(6));
        $second = 'second-'.bin2hex(random_bytes(6));

        $id = $identifiers->of($first);

        self::assertGreaterThan(0, $id);
        self::assertSame($id, $identifiers->of($first), 'Asked again, the same number.');
        self::assertNotSame($id, $identifiers->of($second), 'Another user, another number.');
        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.AdministratorIdentifiers::TABLE.' WHERE user_identifier = ?', [$first]), 'One row per user.');
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

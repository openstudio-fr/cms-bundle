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

namespace OpenStudio\CmsBundle\Symfony\Security;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The integer the product records as the author of what is created or
 * changed (`created_by`, `updated_by`): a Symfony application knows its
 * users by a string, so a table gives each one a number, on their first
 * write, and keeps it.
 */
final readonly class AdministratorIdentifiers
{
    public const string TABLE = 'cms_administrator';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function of(string $userIdentifier): int
    {
        $id = $this->find($userIdentifier);

        if (null !== $id) {
            return $id;
        }

        // Two first requests of the same user at once: the unique key keeps
        // one row, and both read it.
        $this->connection->executeStatement(
            'INSERT INTO '.self::TABLE.' (user_identifier) VALUES (?) ON DUPLICATE KEY UPDATE user_identifier = user_identifier',
            [$userIdentifier],
        );

        return $this->find($userIdentifier) ?? throw new \LogicException(\sprintf('No identifier was kept for "%s".', $userIdentifier));
    }

    /** The table, added to the schema the application generates or migrates. */
    public static function withTable(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $table = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setUnsigned(true)->setAutoincrement(true)->create(),
                // A user identifier, an e-mail address as often as not.
                Column::editor()->setUnquotedName('user_identifier')->setTypeName(Types::STRING)->setLength(255)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(Index::editor()->setUnquotedName('cms_administrator_user_identifier')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('user_identifier')->create())
            ->create();

        return $schema->edit()->addTable($table)->create();
    }

    private function find(string $userIdentifier): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM '.self::TABLE.' WHERE user_identifier = ?', [$userIdentifier]);

        return false === $id ? null : (int) $id;
    }
}

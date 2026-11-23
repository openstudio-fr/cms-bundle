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

namespace OpenStudio\CmsBundle\Symfony\Form;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Form\Storage\ThrottleCounter;
use OpenStudio\CmsBundle\Form\ThrottleScope;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The counters of the rate limit in `cms_form_throttle`, the table of `Config/TheliaMain.sql`. A hit is
 * one `INSERT ... ON DUPLICATE KEY UPDATE`, the count read back by `LAST_INSERT_ID()` on the same
 * connection (the one of the statement, never another of a pool).
 */
final readonly class DbalThrottleCounter implements ThrottleCounter
{
    public const string TABLE = 'cms_form_throttle';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function hit(ThrottleScope $scope, string $subject, \DateTimeImmutable $now, int $windowSeconds): int
    {
        $expiresAt = StoredTime::of($now->modify(\sprintf('+%d seconds', $windowSeconds)));

        // Both assignments read the old `expires_at`: MySQL assigns from left
        // to right and MariaDB may assign at once, and `hits` comes first.
        $this->connection->executeStatement(
            'INSERT INTO `cms_form_throttle` (`scope`, `subject`, `hits`, `expires_at`) '
            .'VALUES (:scope, :subject, LAST_INSERT_ID(1), :expires_at) '
            .'ON DUPLICATE KEY UPDATE '
            .'`hits` = LAST_INSERT_ID(IF(`expires_at` <= :now_for_hits, 1, `hits` + 1)), '
            .'`expires_at` = IF(`expires_at` <= :now_for_window, :renewed_expires_at, `expires_at`)',
            [
                'scope' => $scope->value,
                'subject' => $subject,
                'expires_at' => $expiresAt,
                'now_for_hits' => StoredTime::of($now),
                'now_for_window' => StoredTime::of($now),
                'renewed_expires_at' => $expiresAt,
            ],
        );

        return (int) $this->connection->fetchOne('SELECT LAST_INSERT_ID()');
    }

    public function countClosed(\DateTimeImmutable $now): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `cms_form_throttle` WHERE `expires_at` <= ?', [StoredTime::of($now)]);
    }

    public function removeClosed(\DateTimeImmutable $now): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM `cms_form_throttle` WHERE `expires_at` <= ?', [StoredTime::of($now)]);
    }

    /**
     * The table, as `Config/TheliaMain.sql` makes it.
     */
    public static function withTable(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $table = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('scope')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('subject')->setTypeName(Types::STRING)->setLength(64)->setFixed(true)->create(),
                Column::editor()->setUnquotedName('hits')->setTypeName(Types::INTEGER)->setDefaultValue(0)->create(),
                Column::editor()->setUnquotedName('expires_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('scope', 'subject')->create())
            ->setIndexes(Index::editor()->setUnquotedName('idx_cms_form_throttle_expires_at')->setUnquotedColumnNames('expires_at')->create())
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($table)->create();
    }
}

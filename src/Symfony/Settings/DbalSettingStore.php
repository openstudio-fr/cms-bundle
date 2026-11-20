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

namespace OpenStudio\CmsBundle\Symfony\Settings;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Settings\SettingStore;

/**
 * The settings of the product in a table of the bundle, `cms_setting`: one
 * row per name, a string for a value.
 *
 * The six settings no screen writes come from the configuration of the
 * application (SiteConfiguration): they are read from it, and a write to one
 * of them is refused, since it would never be read back.
 */
final readonly class DbalSettingStore implements SettingStore
{
    public const string TABLE = 'cms_setting';

    public function __construct(
        private Connection $connection,
        private SiteConfiguration $configuration,
    ) {
    }

    public function get(string $name): ?string
    {
        $configured = $this->configuration->settings();

        if (\array_key_exists($name, $configured)) {
            return $configured[$name];
        }

        $value = $this->connection->fetchOne('SELECT value FROM '.self::TABLE.' WHERE name = ?', [$name]);

        return false === $value ? null : (string) $value;
    }

    public function set(string $name, string $value): void
    {
        $this->refuseAConfiguredName($name);

        $this->connection->executeStatement(
            'INSERT INTO '.self::TABLE.' (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$name, $value],
        );
    }

    public function delete(string $name): void
    {
        $this->refuseAConfiguredName($name);

        $this->connection->executeStatement('DELETE FROM '.self::TABLE.' WHERE name = ?', [$name]);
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
                Column::editor()->setUnquotedName('name')->setTypeName(Types::STRING)->setLength(255)->create(),
                // A consent map or a typography is JSON of a few kilobytes.
                Column::editor()->setUnquotedName('value')->setTypeName(Types::TEXT)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('name')->create())
            ->create();

        return $schema->edit()->addTable($table)->create();
    }

    private function refuseAConfiguredName(string $name): void
    {
        if (\array_key_exists($name, $this->configuration->settings())) {
            throw new \LogicException(\sprintf('The setting "%s" is set in the configuration of the application, not stored.', $name));
        }
    }
}

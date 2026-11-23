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

namespace OpenStudio\CmsBundle\Symfony\Script;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Script\Storage\ScriptValues;
use OpenStudio\CmsBundle\Script\Storage\StoredScript;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The snippets in `cms_script`, the table of `Config/TheliaMain.sql`.
 */
final readonly class DbalScriptRows implements ScriptRows
{
    public const string TABLE = 'cms_script';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function all(): array
    {
        return array_map($this->stored(...), $this->connection->fetchAllAssociative('SELECT * FROM '.self::TABLE.' ORDER BY id'));
    }

    public function activeIn(string $placement): array
    {
        return array_map($this->stored(...), $this->connection->fetchAllAssociative(
            'SELECT * FROM '.self::TABLE.' WHERE active = 1 AND placement = ? ORDER BY id',
            [$placement],
        ));
    }

    public function find(int $id): ?StoredScript
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.self::TABLE.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->stored($row);
    }

    public function add(ScriptValues $values, ?int $author): int
    {
        $now = StoredTime::now();
        $this->connection->insert(self::TABLE, $this->columns($values) + [
            'created_by' => $author,
            'updated_by' => $author,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    public function change(int $id, ScriptValues $values, ?int $author): void
    {
        $this->connection->update(self::TABLE, $this->columns($values) + ['updated_by' => $author, 'updated_at' => StoredTime::now()], ['id' => $id]);
    }

    public function remove(int $id): void
    {
        $this->connection->delete(self::TABLE, ['id' => $id]);
    }

    /** The table, added to the schema the application generates or migrates. */
    public static function withTable(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $string = static fn (string $name, int $length, bool $null): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$null)->create();
        $nullableInt = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setNotNull(false)->create();

        $table = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                $string('title', 100, false),
                Column::editor()->setUnquotedName('placement')->setTypeName(Types::STRING)->setLength(20)->setDefaultValue('head')->create(),
                $string('consent_category', 50, true),
                CmsTables::flag('active', false),
                Column::editor()->setUnquotedName('content')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
                $string('note', 500, true),
                $nullableInt('created_by'),
                $nullableInt('updated_by'),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('idx_cms_script_active_placement')->setUnquotedColumnNames('active', 'placement')->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($table)->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function columns(ScriptValues $values): array
    {
        return [
            'title' => $values->title,
            'placement' => $values->placement,
            'consent_category' => $values->consentCategory,
            'active' => $values->active ? 1 : 0,
            'content' => $values->content,
            'note' => $values->note,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function stored(array $row): StoredScript
    {
        return new StoredScript(
            (int) $row['id'],
            (string) $row['title'],
            (string) $row['placement'],
            null === $row['consent_category'] ? null : (string) $row['consent_category'],
            1 === (int) $row['active'],
            null === $row['content'] ? null : (string) $row['content'],
            null === $row['note'] ? null : (string) $row['note'],
            null === $row['created_by'] ? null : (int) $row['created_by'],
            null === $row['updated_by'] ? null : (int) $row['updated_by'],
            null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
            null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at']),
        );
    }
}

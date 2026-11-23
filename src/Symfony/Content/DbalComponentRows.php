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

namespace OpenStudio\CmsBundle\Symfony\Content;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentCodeTakenException;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentRows;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentValues;
use OpenStudio\CmsBundle\Content\Site\Storage\StoredComponent;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Generation\DbalGenerationLedger;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The components in `cms_component`, the table of `Config/TheliaMain.sql`.
 */
final readonly class DbalComponentRows implements ComponentRows
{
    public const string TABLE = 'cms_component';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function all(): array
    {
        return array_map($this->stored(...), $this->connection->fetchAllAssociative('SELECT * FROM '.self::TABLE.' ORDER BY code'));
    }

    public function withStatus(string $status): array
    {
        return array_map($this->stored(...), $this->connection->fetchAllAssociative('SELECT * FROM '.self::TABLE.' WHERE status = ? ORDER BY code', [$status]));
    }

    public function find(string $code): ?StoredComponent
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.self::TABLE.' WHERE code = ?', [$code]);

        return false === $row ? null : $this->stored($row);
    }

    public function findById(int $id): ?StoredComponent
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.self::TABLE.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->stored($row);
    }

    public function add(ComponentValues $values, ?int $author): int
    {
        $now = StoredTime::now();

        try {
            $this->connection->insert(self::TABLE, ['code' => $values->code] + $this->columns($values) + [
                'created_by' => $author,
                'updated_by' => $author,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw new ComponentCodeTakenException(\sprintf('A component already holds the code "%s".', $values->code), 0, $exception);
        }

        return (int) $this->connection->lastInsertId();
    }

    public function rewrite(string $code, ComponentValues $values, ?int $author): void
    {
        $this->connection->update(self::TABLE, $this->columns($values) + ['updated_by' => $author, 'updated_at' => StoredTime::now()], ['code' => $code]);
    }

    public function setStatus(string $code, string $status, ?int $author): void
    {
        $this->connection->update(self::TABLE, ['status' => $status, 'updated_by' => $author, 'updated_at' => StoredTime::now()], ['code' => $code]);
    }

    public function remove(string $code): void
    {
        $this->connection->delete(self::TABLE, ['code' => $code]);
    }

    /** The table, added to the schema the application generates or migrates; its key points to the ledger. */
    public static function withTable(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $string = static fn (string $name, int $length): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->create();
        $longText = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setNotNull(false)->create();
        $nullableInt = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setNotNull(false)->create();

        $table = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                $string('code', 40),
                $string('label', 120),
                $string('description', 500),
                $longText('props'),
                $longText('sample'),
                $longText('template'),
                $longText('css'),
                $longText('provenance'),
                Column::editor()->setUnquotedName('status')->setTypeName(Types::STRING)->setLength(20)->setDefaultValue('draft')->create(),
                $nullableInt('generation_id'),
                $nullableInt('created_by'),
                $nullableInt('updated_by'),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('unq_cms_component_code')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('code')->create(),
                Index::editor()->setUnquotedName('idx_cms_component_generation')->setUnquotedColumnNames('generation_id')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_cms_component_generation')
                    ->setUnquotedReferencingColumnNames('generation_id')
                    ->setUnquotedReferencedTableName(DbalGenerationLedger::TABLE)
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnUpdateAction(ReferentialAction::RESTRICT)
                    ->setOnDeleteAction(ReferentialAction::SET_NULL)
                    ->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($table)->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function columns(ComponentValues $values): array
    {
        return [
            'label' => $values->label,
            'description' => $values->description,
            'props' => $values->props,
            'sample' => $values->sample,
            'template' => $values->template,
            'css' => $values->css,
            'provenance' => $values->provenance,
            'status' => $values->status,
            'generation_id' => $values->generationId,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function stored(array $row): StoredComponent
    {
        $text = static fn (string $column): ?string => null === $row[$column] ? null : (string) $row[$column];
        $int = static fn (string $column): ?int => null === $row[$column] ? null : (int) $row[$column];

        return new StoredComponent(
            (int) $row['id'],
            (string) $row['code'],
            (string) $row['label'],
            (string) $row['description'],
            $text('props'),
            $text('sample'),
            $text('template'),
            $text('css'),
            $text('provenance'),
            (string) $row['status'],
            $int('generation_id'),
            $int('created_by'),
            $int('updated_by'),
            null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
            null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at']),
        );
    }
}

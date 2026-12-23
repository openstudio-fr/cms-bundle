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

namespace OpenStudio\CmsBundle\Symfony\Page;

use Doctrine\DBAL\ArrayParameterType;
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
use OpenStudio\CmsBundle\Page\Storage\PageTypeDescription;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPageType;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The page types in `cms_page_type` and `cms_page_type_i18n`, the tables of `Config/TheliaMain.sql`. Text is stored
 * as it is given: the connection carries four-byte characters. A code is compared by the column, which ignores case
 * and accents.
 */
final readonly class DbalPageTypeRows implements PageTypeRows
{
    public const string TABLE = 'cms_page_type';

    public const string TEXTS = 'cms_page_type_i18n';

    private const string COLUMNS = 'id, code, brief, brief_tone, brief_audience, instructions, fields, applies_to, created_at, updated_at';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function codes(): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn('SELECT code FROM '.self::TABLE.' ORDER BY code'));
    }

    public function has(string $code): bool
    {
        return false !== $this->connection->fetchOne('SELECT 1 FROM '.self::TABLE.' WHERE code = ? LIMIT 1', [$code]);
    }

    public function type(string $code): ?StoredPageType
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE code = ?', [$code]);

        return false === $row ? null : $this->stored([$row])[0];
    }

    public function types(): array
    {
        return $this->stored($this->connection->fetchAllAssociative('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' ORDER BY code'));
    }

    public function fieldsOf(string $code): ?string
    {
        $fields = $this->connection->fetchOne('SELECT fields FROM '.self::TABLE.' WHERE code = ?', [$code]);

        return \is_string($fields) ? $fields : null;
    }

    public function add(string $code): ?int
    {
        $now = StoredTime::now();

        try {
            $this->connection->insert(self::TABLE, ['code' => $code, 'created_at' => $now, 'updated_at' => $now]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        return (int) $this->connection->lastInsertId();
    }

    public function describe(string $code, string $locale, ?string $title, ?string $description, PageTypeDescription $values): int
    {
        return $this->connection->transactional(function (Connection $connection) use ($code, $locale, $title, $description, $values): int {
            $id = $this->idOf($code);
            $now = StoredTime::now();
            $columns = [
                'brief' => $values->brief,
                'brief_tone' => $values->briefTone,
                'brief_audience' => $values->briefAudience,
                'instructions' => $values->instructions,
            ];

            if (null !== $values->fields) {
                $columns['fields'] = $values->fields;
            }

            if (null === $id) {
                $connection->insert(self::TABLE, ['code' => $code, 'created_at' => $now, 'updated_at' => $now] + $columns);
                $id = (int) $connection->lastInsertId();
            } else {
                $connection->update(self::TABLE, ['updated_at' => $now] + $columns, ['id' => $id]);
            }

            $connection->executeStatement(
                'INSERT INTO '.self::TEXTS.' (id, locale, title, description) VALUES (?, ?, ?, ?)'
                .' ON DUPLICATE KEY UPDATE title = VALUES(title), description = VALUES(description)',
                [$id, $locale, $title, $description],
            );

            return $id;
        });
    }

    public function writeFields(string $code, ?string $fields): int
    {
        return $this->writeColumn($code, 'fields', $fields);
    }

    public function writeAppliesTo(string $code, ?string $appliesTo): int
    {
        return $this->writeColumn($code, 'applies_to', $appliesTo);
    }

    private function writeColumn(string $code, string $column, ?string $value): int
    {
        $id = $this->idOf($code);
        $now = StoredTime::now();

        if (null === $id) {
            $this->connection->insert(self::TABLE, ['code' => $code, $column => $value, 'created_at' => $now, 'updated_at' => $now]);

            return (int) $this->connection->lastInsertId();
        }

        $this->connection->update(self::TABLE, [$column => $value, 'updated_at' => $now], ['id' => $id]);

        return $id;
    }

    public function delete(string $code): void
    {
        // The texts go by the key, as in Thelia.
        $this->connection->executeStatement('DELETE FROM '.self::TABLE.' WHERE code = ?', [$code]);
    }

    /**
     * The tables, as `Config/TheliaMain.sql` makes them.
     */
    public static function withTables(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $text = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setNotNull(false)->create();
        $short = static fn (string $name, int $length): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(false)->create();

        $types = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('code')->setTypeName(Types::STRING)->setLength(50)->create(),
                $text('brief'),
                $short('brief_tone', 200),
                $short('brief_audience', 200),
                $text('instructions'),
                $text('fields'),
                $text('applies_to'),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('unq_cms_page_type_code')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('code')->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        $texts = Table::editor()
            ->setUnquotedName(self::TEXTS)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('locale')->setTypeName(Types::STRING)->setLength(5)->setDefaultValue('en_US')->create(),
                $short('title', 255),
                Column::editor()->setUnquotedName('description')->setTypeName(Types::TEXT)->setLength(65535)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id', 'locale')->create())
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('cms_page_type_i18n_fk_7b1d2a')
                    ->setUnquotedReferencingColumnNames('id')
                    ->setUnquotedReferencedTableName(self::TABLE)
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($types)->addTable($texts)->create();
    }

    private function idOf(string $code): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM '.self::TABLE.' WHERE code = ?', [$code]);

        return false === $id ? null : (int) $id;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<StoredPageType>
     */
    private function stored(array $rows): array
    {
        $titles = [];
        $descriptions = [];

        if ([] !== $rows) {
            $texts = $this->connection->fetchAllAssociative(
                'SELECT id, locale, title, description FROM '.self::TEXTS.' WHERE id IN (?) ORDER BY locale',
                [array_map(static fn (array $row): int => (int) $row['id'], $rows)],
                [ArrayParameterType::INTEGER],
            );

            foreach ($texts as $text) {
                $titles[(int) $text['id']][(string) $text['locale']] = null === $text['title'] ? null : (string) $text['title'];
                $descriptions[(int) $text['id']][(string) $text['locale']] = null === $text['description'] ? null : (string) $text['description'];
            }
        }

        $nullable = static fn (mixed $value): ?string => null === $value ? null : (string) $value;

        return array_map(static fn (array $row): StoredPageType => new StoredPageType(
            (int) $row['id'],
            (string) $row['code'],
            $nullable($row['brief']),
            $nullable($row['brief_tone']),
            $nullable($row['brief_audience']),
            $nullable($row['instructions']),
            $nullable($row['fields']),
            $titles[(int) $row['id']] ?? [],
            $descriptions[(int) $row['id']] ?? [],
            null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
            null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at']),
            $nullable($row['applies_to']),
        ), $rows);
    }
}

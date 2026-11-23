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

namespace OpenStudio\CmsBundle\Symfony\Skill;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Skill\Storage\SkillCodeTakenException;
use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Skill\Storage\SkillValues;
use OpenStudio\CmsBundle\Skill\Storage\StoredSkill;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The skills in `cms_skill`, the table of `Config/TheliaMain.sql`.
 */
final readonly class DbalSkillRows implements SkillRows
{
    public const string TABLE = 'cms_skill';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function all(): array
    {
        return array_map($this->stored(...), $this->connection->fetchAllAssociative('SELECT * FROM '.self::TABLE.' ORDER BY position, code'));
    }

    public function find(string $code): ?StoredSkill
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.self::TABLE.' WHERE code = ?', [$code]);

        return false === $row ? null : $this->stored($row);
    }

    public function add(SkillValues $values): int
    {
        $now = StoredTime::now();

        try {
            $this->connection->insert(self::TABLE, [
                'code' => $values->code,
                'name' => $values->name,
                'description' => $values->description,
                'body' => $values->body,
                'shipped_body' => $values->shippedBody,
                'origin' => $values->origin,
                'position' => $values->position,
                'enabled' => $values->enabled ? 1 : 0,
                'always' => $values->always ? 1 : 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw new SkillCodeTakenException(\sprintf('A skill already holds the code "%s".', $values->code), 0, $exception);
        }

        return (int) $this->connection->lastInsertId();
    }

    public function write(string $code, string $body, bool $enabled, ?int $position, ?int $author): void
    {
        $columns = ['body' => $body, 'enabled' => $enabled ? 1 : 0, 'updated_by' => $author, 'updated_at' => StoredTime::now()];

        if (null !== $position) {
            $columns['position'] = $position;
        }

        $this->connection->update(self::TABLE, $columns, ['code' => $code]);
    }

    public function setBody(string $code, ?string $body, ?int $author): void
    {
        $this->connection->update(self::TABLE, ['body' => $body, 'updated_by' => $author, 'updated_at' => StoredTime::now()], ['code' => $code]);
    }

    public function moveTo(string $code, int $position): void
    {
        $this->connection->update(self::TABLE, ['position' => $position, 'updated_at' => StoredTime::now()], ['code' => $code]);
    }

    public function reship(string $code, string $name, ?string $description, string $shippedBody, bool $always, bool $replaceBody): void
    {
        $columns = ['name' => $name, 'description' => $description, 'shipped_body' => $shippedBody, 'always' => $always ? 1 : 0, 'updated_at' => StoredTime::now()];

        if ($replaceBody) {
            $columns['body'] = $shippedBody;
        }

        $this->connection->update(self::TABLE, $columns, ['code' => $code]);
    }

    /** The table, added to the schema the application generates or migrates. */
    public static function withTable(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $longText = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setNotNull(false)->create();

        $table = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('code')->setTypeName(Types::STRING)->setLength(50)->create(),
                Column::editor()->setUnquotedName('name')->setTypeName(Types::STRING)->setLength(120)->create(),
                Column::editor()->setUnquotedName('description')->setTypeName(Types::STRING)->setLength(500)->setNotNull(false)->create(),
                $longText('body'),
                $longText('shipped_body'),
                Column::editor()->setUnquotedName('origin')->setTypeName(Types::STRING)->setLength(20)->setDefaultValue('module')->create(),
                Column::editor()->setUnquotedName('position')->setTypeName(Types::INTEGER)->setDefaultValue(0)->create(),
                CmsTables::flag('enabled', true),
                CmsTables::flag('always', false),
                Column::editor()->setUnquotedName('updated_by')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('unq_cms_skill_code')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('code')->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($table)->create();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function stored(array $row): StoredSkill
    {
        $text = static fn (string $column): ?string => null === $row[$column] ? null : (string) $row[$column];

        return new StoredSkill(
            (int) $row['id'],
            (string) $row['code'],
            (string) $row['name'],
            $text('description'),
            $text('body'),
            $text('shipped_body'),
            (string) $row['origin'],
            (int) $row['position'],
            1 === (int) $row['enabled'],
            1 === (int) $row['always'],
            null === $row['updated_by'] ? null : (int) $row['updated_by'],
            null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
            null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at']),
        );
    }
}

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

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Page\PageTagExistsException;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Page\Storage\StoredTag;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The tags in `cms_tag`, the table of `Config/TheliaMain.sql`. A name is compared by the column, which ignores case
 * and accents. The key from `cms_page` comes with the table of the pages.
 */
final readonly class DbalPageTagRows implements PageTagRows
{
    public const string TABLE = 'cms_tag';

    private const string COLUMNS = 'id, name, color, text_color, created_at, updated_at';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function all(): array
    {
        return array_map($this->stored(...), $this->connection->fetchAllAssociative('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' ORDER BY name'));
    }

    public function find(int $id): ?StoredTag
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->stored($row);
    }

    public function findByName(string $name): ?StoredTag
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE name = ?', [$name]);

        return false === $row ? null : $this->stored($row);
    }

    public function add(string $name, ?string $color, ?string $textColor): StoredTag
    {
        $now = StoredTime::now();

        try {
            $this->connection->insert(self::TABLE, ['name' => $name, 'color' => $color, 'text_color' => $textColor, 'created_at' => $now, 'updated_at' => $now]);
        } catch (UniqueConstraintViolationException) {
            throw new PageTagExistsException($name);
        }

        $tag = $this->find((int) $this->connection->lastInsertId());
        \assert(null !== $tag);

        return $tag;
    }

    public function rename(int $id, string $name): void
    {
        try {
            $this->connection->executeStatement('UPDATE '.self::TABLE.' SET name = ?, updated_at = ? WHERE id = ?', [$name, StoredTime::now(), $id]);
        } catch (UniqueConstraintViolationException) {
            throw new PageTagExistsException($name);
        }
    }

    public function recolor(int $id, ?string $color, ?string $textColor): void
    {
        $this->connection->executeStatement('UPDATE '.self::TABLE.' SET color = ?, text_color = ?, updated_at = ? WHERE id = ?', [$color, $textColor, StoredTime::now(), $id]);
    }

    public function delete(int $id): void
    {
        $this->connection->delete(self::TABLE, ['id' => $id]);
    }

    /**
     * The table, as `Config/TheliaMain.sql` makes it.
     */
    public static function withTable(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $short = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength(16)->setNotNull(false)->create();

        $table = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('name')->setTypeName(Types::STRING)->setLength(100)->create(),
                $short('color'),
                $short('text_color'),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('unq_cms_tag_name')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('name')->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($table)->create();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function stored(array $row): StoredTag
    {
        return new StoredTag(
            (int) $row['id'],
            (string) $row['name'],
            null === $row['color'] ? null : (string) $row['color'],
            null === $row['text_color'] ? null : (string) $row['text_color'],
            null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
            null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at']),
        );
    }
}

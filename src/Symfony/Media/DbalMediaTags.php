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

namespace OpenStudio\CmsBundle\Symfony\Media;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Media\Library\MediaTag;
use OpenStudio\CmsBundle\Media\Library\MediaTags;

/**
 * The tags of the media library in tables of the bundle: `cms_media_tag` (a
 * colour), `cms_media_tag_title` (a title per language) and `cms_media_tag_link`
 * (a record and a tag, once). The links go with the record or the tag that
 * they bind, by the foreign keys. `cms_tag`, the tags of the pages, is not
 * touched.
 *
 * Titles are compared lower-cased in the query, never by the collation.
 */
final readonly class DbalMediaTags implements MediaTags
{
    public const string TABLE = 'cms_media_tag';
    public const string TITLE_TABLE = 'cms_media_tag_title';
    public const string LINK_TABLE = 'cms_media_tag_link';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function create(array $titles, ?string $colour = null): int
    {
        return $this->connection->transactional(static function (Connection $connection) use ($titles, $colour): int {
            $connection->insert(
                self::TABLE,
                ['colour' => $colour, 'created_at' => new \DateTimeImmutable()],
                ['created_at' => Types::DATETIME_IMMUTABLE],
            );
            $id = (int) $connection->lastInsertId();

            foreach ($titles as $locale => $title) {
                $connection->insert(self::TITLE_TABLE, ['tag_id' => $id, 'locale' => (string) $locale, 'title' => $title]);
            }

            return $id;
        });
    }

    public function findMany(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $colours = [];

        foreach ($this->connection->fetchAllAssociative(
            'SELECT id, colour FROM '.self::TABLE.' WHERE id IN (?)',
            [$ids],
            [ArrayParameterType::INTEGER],
        ) as $row) {
            $colours[(int) $row['id']] = null === $row['colour'] ? null : (string) $row['colour'];
        }

        $titles = [];

        foreach ($this->connection->fetchAllAssociative(
            'SELECT tag_id, locale, title FROM '.self::TITLE_TABLE.' WHERE tag_id IN (?) ORDER BY locale',
            [$ids],
            [ArrayParameterType::INTEGER],
        ) as $row) {
            $titles[(int) $row['tag_id']][(string) $row['locale']] = (string) $row['title'];
        }

        $tags = [];

        foreach ($ids as $id) {
            if (\array_key_exists($id, $colours)) {
                $tags[$id] = new MediaTag($id, $titles[$id] ?? [], $colours[$id]);
            }
        }

        return $tags;
    }

    public function titled(string $title): array
    {
        return $this->tagIds('LOWER(title) = ?', mb_strtolower($title, 'UTF-8'));
    }

    public function titledLike(string $text): array
    {
        return $this->tagIds('LOWER(title) LIKE ?', LikePattern::containing($text));
    }

    public function link(int $record, int $tag): void
    {
        try {
            $this->connection->insert(self::LINK_TABLE, ['media_id' => $record, 'tag_id' => $tag]);
        } catch (UniqueConstraintViolationException) {
            // Linked already.
        }
    }

    public function unlink(int $record, int $tag): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM '.self::LINK_TABLE.' WHERE media_id = ? AND tag_id = ?',
            [$record, $tag],
        );
    }

    public function tagsOf(array $records): array
    {
        if ([] === $records) {
            return [];
        }

        $tags = [];

        foreach ($this->connection->fetchAllAssociative(
            'SELECT media_id, tag_id FROM '.self::LINK_TABLE.' WHERE media_id IN (?) ORDER BY tag_id',
            [$records],
            [ArrayParameterType::INTEGER],
        ) as $row) {
            $tags[(int) $row['media_id']][] = (int) $row['tag_id'];
        }

        return $tags;
    }

    public function recordsTagged(int $tag): array
    {
        return array_map(
            intval(...),
            $this->connection->fetchFirstColumn('SELECT media_id FROM '.self::LINK_TABLE.' WHERE tag_id = ? ORDER BY media_id', [$tag], [ParameterType::INTEGER]),
        );
    }

    /** The tables, added to the schema the application generates or migrates. */
    public static function withTables(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $tag = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('colour')->setTypeName(Types::STRING)->setLength(32)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('created_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->create();

        $title = Table::editor()
            ->setUnquotedName(self::TITLE_TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('tag_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('locale')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('title')->setTypeName(Types::STRING)->setLength(255)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('tag_id', 'locale')->create())
            ->setForeignKeyConstraints(self::cascadeFrom('fk_cms_media_tag_title_tag', 'tag_id', self::TABLE, 'id'))
            ->create();

        $link = Table::editor()
            ->setUnquotedName(self::LINK_TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('media_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('tag_id')->setTypeName(Types::INTEGER)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('media_id', 'tag_id')->create())
            ->setForeignKeyConstraints(
                self::cascadeFrom('fk_cms_media_tag_link_media', 'media_id', DbalMediaLibrary::TABLE, 'id'),
                self::cascadeFrom('fk_cms_media_tag_link_tag', 'tag_id', self::TABLE, 'id'),
            )
            ->create();

        return $schema->edit()->addTable($tag)->addTable($title)->addTable($link)->create();
    }

    /**
     * @return list<int> the oldest tag first
     */
    private function tagIds(string $titleCondition, string $parameter): array
    {
        return array_map(
            intval(...),
            $this->connection->fetchFirstColumn(
                'SELECT id FROM '.self::TABLE.' WHERE EXISTS (SELECT 1 FROM '.self::TITLE_TABLE.' WHERE tag_id = '.self::TABLE.'.id AND '.$titleCondition.') ORDER BY created_at, id',
                [$parameter],
            ),
        );
    }

    private static function cascadeFrom(string $name, string $column, string $table, string $referenced): ForeignKeyConstraint
    {
        // Named: a key with no name is dropped by `DROP FOREIGN KEY ` with no name in the `down()` of a generated migration.
        return ForeignKeyConstraint::editor()
            ->setUnquotedName($name)
            ->setUnquotedReferencingColumnNames($column)
            ->setUnquotedReferencedTableName($table)
            ->setUnquotedReferencedColumnNames($referenced)
            ->setOnDeleteAction(ReferentialAction::CASCADE)
            ->create();
    }
}

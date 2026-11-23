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
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The pages in `cms_page` and `cms_page_i18n`, the tables of `Config/TheliaMain.sql`. Text is stored as it is given:
 * the connection carries four-byte characters.
 */
final readonly class DbalPageRows implements PageRows
{
    public const string TABLE = 'cms_page';

    public const string TEXTS = 'cms_page_i18n';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function find(int $id): ?StoredPage
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, parent, position, visible, page_type, model, content_kind, title_band, fields, image_id, tag_id,'
            .' publish_at, unpublish_at, deleted_at, created_by, updated_by, created_at, updated_at FROM '.self::TABLE.' WHERE id = ?',
            [$id],
        );

        if (false === $row) {
            return null;
        }

        return new StoredPage(
            (int) $row['id'],
            (int) $row['parent'],
            (int) $row['position'],
            (int) $row['visible'],
            (string) $row['page_type'],
            (int) $row['model'],
            self::text($row['content_kind']),
            (int) $row['title_band'],
            self::text($row['fields']),
            self::number($row['image_id']),
            self::number($row['tag_id']),
            self::date($row['publish_at']),
            self::date($row['unpublish_at']),
            self::date($row['deleted_at']),
            self::number($row['created_by']),
            self::number($row['updated_by']),
            self::date($row['created_at']),
            self::date($row['updated_at']),
        );
    }

    public function textsIn(int $id, string $locale): StoredPageTexts
    {
        $row = $this->connection->fetchAssociative(
            'SELECT title, slug, fixed_url, chapo, description, meta_title, meta_description, og_title, og_description, og_image_id,'
            .' twitter_card, canonical, noindex, nofollow, translated_fields FROM '.self::TEXTS.' WHERE id = ? AND locale = ?',
            [$id, $locale],
        );

        if (false === $row) {
            return new StoredPageTexts($locale);
        }

        return new StoredPageTexts(
            $locale,
            self::text($row['title']),
            self::text($row['slug']),
            self::text($row['fixed_url']),
            self::text($row['chapo']),
            self::text($row['description']),
            self::text($row['meta_title']),
            self::text($row['meta_description']),
            self::text($row['og_title']),
            self::text($row['og_description']),
            self::number($row['og_image_id']),
            self::text($row['twitter_card']),
            self::text($row['canonical']),
            (int) $row['noindex'],
            (int) $row['nofollow'],
            self::text($row['translated_fields']),
        );
    }

    /**
     * The tables, as `Config/TheliaMain.sql` makes them, the key to `cms_tag` included.
     */
    public static function withTables(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $text = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setNotNull(false)->create();
        $short = static fn (string $name, int $length): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(false)->create();
        $integer = static fn (string $name, bool $required = false): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setNotNull($required)->create();
        $counter = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setDefaultValue(0)->create();

        $pages = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                $counter('parent'),
                $counter('position'),
                CmsTables::flag('visible', true),
                Column::editor()->setUnquotedName('page_type')->setTypeName(Types::STRING)->setLength(50)->setDefaultValue('default')->create(),
                CmsTables::flag('model', false),
                $short('content_kind', 32),
                CmsTables::flag('title_band', true),
                $text('fields'),
                $integer('image_id'),
                $integer('tag_id'),
                CmsTables::timestamp('publish_at'),
                CmsTables::timestamp('unpublish_at'),
                CmsTables::timestamp('deleted_at'),
                $integer('created_by'),
                $integer('updated_by'),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('idx_cms_page_parent')->setUnquotedColumnNames('parent')->create(),
                Index::editor()->setUnquotedName('idx_cms_page_parent_position')->setUnquotedColumnNames('parent', 'position')->create(),
                Index::editor()->setUnquotedName('idx_cms_page_deleted_at')->setUnquotedColumnNames('deleted_at')->create(),
                Index::editor()->setUnquotedName('idx_cms_page_tag')->setUnquotedColumnNames('tag_id')->create(),
                Index::editor()->setUnquotedName('idx_cms_page_page_type')->setUnquotedColumnNames('page_type')->create(),
                Index::editor()->setUnquotedName('idx_cms_page_content_kind')->setUnquotedColumnNames('content_kind')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_cms_page_tag')
                    ->setUnquotedReferencingColumnNames('tag_id')
                    ->setUnquotedReferencedTableName(DbalPageTagRows::TABLE)
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnUpdateAction(ReferentialAction::RESTRICT)
                    ->setOnDeleteAction(ReferentialAction::SET_NULL)
                    ->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        $texts = Table::editor()
            ->setUnquotedName(self::TEXTS)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('locale')->setTypeName(Types::STRING)->setLength(5)->setDefaultValue('en_US')->create(),
                $short('title', 255),
                $short('slug', 255),
                $short('fixed_url', 255),
                Column::editor()->setUnquotedName('chapo')->setTypeName(Types::TEXT)->setLength(65535)->setNotNull(false)->create(),
                $text('description'),
                $short('meta_title', 255),
                Column::editor()->setUnquotedName('meta_description')->setTypeName(Types::TEXT)->setLength(65535)->setNotNull(false)->create(),
                $short('og_title', 255),
                Column::editor()->setUnquotedName('og_description')->setTypeName(Types::TEXT)->setLength(65535)->setNotNull(false)->create(),
                $integer('og_image_id'),
                $short('twitter_card', 20),
                $short('canonical', 2048),
                CmsTables::flag('noindex', false),
                CmsTables::flag('nofollow', false),
                $text('translated_fields'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id', 'locale')->create())
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('cms_page_i18n_fk_058391')
                    ->setUnquotedReferencingColumnNames('id')
                    ->setUnquotedReferencedTableName(self::TABLE)
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($pages)->addTable($texts)->create();
    }

    private static function text(mixed $value): ?string
    {
        return null === $value ? null : (string) $value;
    }

    private static function number(mixed $value): ?int
    {
        return null === $value ? null : (int) $value;
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        return null === $value ? null : StoredTime::read((string) $value);
    }
}

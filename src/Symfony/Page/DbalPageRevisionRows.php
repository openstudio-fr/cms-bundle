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
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\Revision;
use OpenStudio\CmsBundle\Page\Storage\PageRevisionRows;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The versions of the pages in `cms_page_revision`, the table of `Config/TheliaMain.sql`. Four-byte characters are
 * stored as they are.
 */
final readonly class DbalPageRevisionRows implements PageRevisionRows
{
    public const string TABLE = 'cms_page_revision';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function add(int $pageId, string $locale, ContentSnapshot $snapshot, ?string $label, ?int $createdBy): void
    {
        $now = StoredTime::now();
        $this->connection->insert(self::TABLE, [
            'page_id' => $pageId,
            'locale' => $locale,
            'document' => $snapshot->document,
            'html' => $snapshot->html,
            'provenance' => $snapshot->provenance,
            'label' => $label,
            'created_by' => $createdBy,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function revisions(int $pageId, string $locale, ?string $label, int $offset = 0, ?int $limit = null): array
    {
        [$where, $params] = $this->where($pageId, $locale, $label);
        // A LIMIT is mandatory with an OFFSET in MySQL: the largest count there is when none is given.
        $sql = 'SELECT id, document, html, provenance, created_at FROM '.self::TABLE.' WHERE '.$where
            .' ORDER BY created_at DESC, id DESC LIMIT '.(null === $limit ? '18446744073709551615' : max(0, $limit)).' OFFSET '.max(0, $offset);

        return array_map($this->revision(...), $this->connection->fetchAllAssociative($sql, $params));
    }

    public function find(int $pageId, string $locale, ?string $label, int $revisionId): ?Revision
    {
        [$where, $params] = $this->where($pageId, $locale, $label);
        $row = $this->connection->fetchAssociative('SELECT id, document, html, provenance, created_at FROM '.self::TABLE.' WHERE '.$where.' AND id = ?', [...$params, $revisionId]);

        return false === $row ? null : $this->revision($row);
    }

    public function remove(int $pageId, string $locale, int $revisionId): void
    {
        $this->connection->executeStatement('DELETE FROM '.self::TABLE.' WHERE page_id = ? AND locale = ? AND id = ?', [$pageId, $locale, $revisionId]);
    }

    /**
     * The table, as `Config/TheliaMain.sql` makes it, the key to `cms_page` included.
     */
    public static function withTable(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $text = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setNotNull(false)->create();

        $table = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('page_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('locale')->setTypeName(Types::STRING)->setLength(5)->create(),
                $text('document'),
                $text('html'),
                $text('provenance'),
                Column::editor()->setUnquotedName('label')->setTypeName(Types::STRING)->setLength(60)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('created_by')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(Index::editor()->setUnquotedName('idx_cms_page_revision_page_locale')->setUnquotedColumnNames('page_id', 'locale')->create())
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_cms_page_revision_page')
                    ->setUnquotedReferencingColumnNames('page_id')
                    ->setUnquotedReferencedTableName(DbalPageRows::TABLE)
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnUpdateAction(ReferentialAction::RESTRICT)
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($table)->create();
    }

    /**
     * @return array{string, list<mixed>}
     */
    private function where(int $pageId, string $locale, ?string $label): array
    {
        return null === $label
            ? ['page_id = ? AND locale = ? AND label IS NULL', [$pageId, $locale]]
            : ['page_id = ? AND locale = ? AND label = ?', [$pageId, $locale, $label]];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function revision(array $row): Revision
    {
        return new Revision(
            (int) $row['id'],
            null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
            new ContentSnapshot(
                null === $row['document'] ? null : (string) $row['document'],
                null === $row['html'] ? null : (string) $row['html'],
                null === $row['provenance'] ? null : (string) $row['provenance'],
            ),
        );
    }
}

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
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Page\Document\PageDocumentText;
use OpenStudio\CmsBundle\Page\Document\StoredPageDocument;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The files of the pages in `cms_page_document` and `cms_page_document_i18n`,
 * the tables of `Config/TheliaMain.sql`. Text is stored as it is given: the
 * connection carries four-byte characters.
 *
 * The key from a document to its page comes with the table of the pages.
 */
final readonly class DbalPageDocuments implements PageDocuments
{
    public const string TABLE = 'cms_page_document';

    public const string TEXTS = 'cms_page_document_i18n';

    private const string COLUMNS = 'id, page_id, file, original_name, mime_type, size, position';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function ofPage(int $pageId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE page_id = ? ORDER BY position, id',
            [$pageId],
        );

        $texts = $this->textsOf(array_map(static fn (array $row): int => (int) $row['id'], $rows));

        return array_map(fn (array $row): StoredPageDocument => $this->stored($row, $texts[(int) $row['id']] ?? []), $rows);
    }

    public function find(int $documentId): ?StoredPageDocument
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE id = ?', [$documentId]);

        return false === $row ? null : $this->stored($row, $this->textsOf([$documentId])[$documentId] ?? []);
    }

    public function add(int $pageId, string $file, string $originalName, string $mimeType, int $size, int $position, array $texts = []): int
    {
        $now = StoredTime::now();

        return $this->connection->transactional(static function (Connection $connection) use ($pageId, $file, $originalName, $mimeType, $size, $position, $texts, $now): int {
            $connection->insert(self::TABLE, [
                'page_id' => $pageId,
                'file' => $file,
                'original_name' => $originalName,
                'mime_type' => $mimeType,
                'size' => $size,
                'position' => $position,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $id = (int) $connection->lastInsertId();

            foreach ($texts as $locale => $text) {
                $connection->insert(self::TEXTS, ['id' => $id, 'locale' => $locale, 'title' => $text->title, 'description' => $text->description]);
            }

            return $id;
        });
    }

    public function describe(int $documentId, string $locale, PageDocumentText $text): void
    {
        // INSERT … SELECT: no row of text without its document.
        $this->connection->executeStatement(
            'INSERT INTO '.self::TEXTS.' (id, locale, title, description) SELECT id, ?, ?, ? FROM '.self::TABLE.' WHERE id = ?'
            .' ON DUPLICATE KEY UPDATE title = VALUES(title), description = VALUES(description)',
            [$locale, $text->title, $text->description, $documentId],
        );
    }

    public function reposition(array $positions): void
    {
        $now = StoredTime::now();

        foreach ($positions as $documentId => $position) {
            $this->connection->executeStatement(
                'UPDATE '.self::TABLE.' SET position = ?, updated_at = ? WHERE id = ? AND position <> ?',
                [$position, $now, $documentId, $position],
            );
        }
    }

    public function delete(int $documentId): void
    {
        // The texts go by the key, as in Thelia.
        $this->connection->delete(self::TABLE, ['id' => $documentId]);
    }

    /** The two tables, added to the schema the application generates or migrates, the key to `cms_page` included. */
    public static function withTables(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $documents = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('page_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('file')->setTypeName(Types::STRING)->setLength(255)->create(),
                Column::editor()->setUnquotedName('original_name')->setTypeName(Types::STRING)->setLength(255)->create(),
                Column::editor()->setUnquotedName('mime_type')->setTypeName(Types::STRING)->setLength(127)->create(),
                Column::editor()->setUnquotedName('size')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('position')->setTypeName(Types::INTEGER)->setDefaultValue(0)->create(),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('unq_cms_page_document_file')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('file')->create(),
                Index::editor()->setUnquotedName('idx_cms_page_document_page_position')->setUnquotedColumnNames('page_id', 'position')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_cms_page_document_page')
                    ->setUnquotedReferencingColumnNames('page_id')
                    ->setUnquotedReferencedTableName(DbalPageRows::TABLE)
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnUpdateAction(ReferentialAction::RESTRICT)
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        $texts = Table::editor()
            ->setUnquotedName(self::TEXTS)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('locale')->setTypeName(Types::STRING)->setLength(5)->setDefaultValue('en_US')->create(),
                Column::editor()->setUnquotedName('title')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('description')->setTypeName(Types::TEXT)->setLength(65535)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id', 'locale')->create())
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('cms_page_document_i18n_fk_44bfb8')
                    ->setUnquotedReferencingColumnNames('id')
                    ->setUnquotedReferencedTableName(self::TABLE)
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($documents)->addTable($texts)->create();
    }

    /**
     * @param list<int> $documentIds
     *
     * @return array<int, array<string, PageDocumentText>>
     */
    private function textsOf(array $documentIds): array
    {
        if ([] === $documentIds) {
            return [];
        }

        $texts = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, locale, title, description FROM '.self::TEXTS.' WHERE id IN (?) ORDER BY locale',
            [$documentIds],
            [ArrayParameterType::INTEGER],
        );

        foreach ($rows as $row) {
            $texts[(int) $row['id']][(string) $row['locale']] = new PageDocumentText(
                null === $row['title'] ? null : (string) $row['title'],
                null === $row['description'] ? null : (string) $row['description'],
            );
        }

        return $texts;
    }

    /**
     * @param array<string, mixed>            $row
     * @param array<string, PageDocumentText> $texts
     */
    private function stored(array $row, array $texts): StoredPageDocument
    {
        return new StoredPageDocument(
            id: (int) $row['id'],
            pageId: (int) $row['page_id'],
            file: (string) $row['file'],
            originalName: (string) $row['original_name'],
            mimeType: (string) $row['mime_type'],
            size: (int) $row['size'],
            position: (int) $row['position'],
            texts: $texts,
        );
    }
}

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
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\Storage\ContentStepRows;
use OpenStudio\CmsBundle\Content\Editing\Storage\StepValues;
use OpenStudio\CmsBundle\Content\Editing\Storage\StoredStep;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The steps of Undo in `cms_content_step`, the table of `Config/TheliaMain.sql`. No key points to the content.
 */
final readonly class DbalContentStepRows implements ContentStepRows
{
    public const string TABLE = 'cms_content_step';

    private const string COLUMNS = 'id, action, section, document_before, provenance_before, document_after, provenance_after, undone, created_by, created_at, updated_at';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function add(ContentKey $key, StepValues $values): int
    {
        $now = StoredTime::now();
        $this->connection->insert(self::TABLE, [
            'content_kind' => $key->kind,
            'content_id' => $key->id,
            'locale' => $key->locale,
            'action' => $values->action,
            'section' => $values->section,
            'document_before' => $values->documentBefore,
            'provenance_before' => $values->provenanceBefore,
            'document_after' => $values->documentAfter,
            'provenance_after' => $values->provenanceAfter,
            'undone' => 0,
            'created_by' => $values->createdBy,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    public function latestDone(ContentKey $key): ?StoredStep
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE content_kind = ? AND content_id = ? AND locale = ? AND undone = 0 ORDER BY id DESC LIMIT 1',
            [$key->kind, $key->id, $key->locale],
        );

        return false === $row ? null : $this->stored($row);
    }

    public function firstUndone(ContentKey $key): ?StoredStep
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE content_kind = ? AND content_id = ? AND locale = ? AND undone = 1 ORDER BY id ASC LIMIT 1',
            [$key->kind, $key->id, $key->locale],
        );

        return false === $row ? null : $this->stored($row);
    }

    public function markUndone(ContentKey $key, int $id, string $documentBefore): void
    {
        $this->connection->executeStatement(
            'UPDATE '.self::TABLE.' SET document_before = ?, undone = 1, updated_at = ? WHERE id = ? AND content_kind = ? AND content_id = ? AND locale = ?',
            [$documentBefore, StoredTime::now(), $id, $key->kind, $key->id, $key->locale],
        );
    }

    public function markRedone(ContentKey $key, int $id, string $documentAfter): void
    {
        $this->connection->executeStatement(
            'UPDATE '.self::TABLE.' SET document_after = ?, undone = 0, updated_at = ? WHERE id = ? AND content_kind = ? AND content_id = ? AND locale = ?',
            [$documentAfter, StoredTime::now(), $id, $key->kind, $key->id, $key->locale],
        );
    }

    public function removeUndone(ContentKey $key): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM '.self::TABLE.' WHERE content_kind = ? AND content_id = ? AND locale = ? AND undone = 1',
            [$key->kind, $key->id, $key->locale],
        );
    }

    public function keepLatest(ContentKey $key, int $kept): int
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT id FROM '.self::TABLE.' WHERE content_kind = ? AND content_id = ? AND locale = ? ORDER BY id DESC LIMIT '.max(0, $kept),
            [$key->kind, $key->id, $key->locale],
        );

        if (\count($ids) < $kept || [] === $ids) {
            return 0;
        }

        return (int) $this->connection->executeStatement(
            'DELETE FROM '.self::TABLE.' WHERE content_kind = ? AND content_id = ? AND locale = ? AND id < ?',
            [$key->kind, $key->id, $key->locale, min(array_map(intval(...), $ids))],
        );
    }

    public function removeOfContent(string $kind, int $contentId): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM '.self::TABLE.' WHERE content_kind = ? AND content_id = ?', [$kind, $contentId]);
    }

    /**
     * The table, as `Config/TheliaMain.sql` makes it.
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
                Column::editor()->setUnquotedName('content_kind')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('content_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('locale')->setTypeName(Types::STRING)->setLength(5)->create(),
                Column::editor()->setUnquotedName('action')->setTypeName(Types::STRING)->setLength(20)->create(),
                Column::editor()->setUnquotedName('section')->setTypeName(Types::STRING)->setLength(120)->setNotNull(false)->create(),
                $text('document_before'),
                $text('provenance_before'),
                $text('document_after'),
                $text('provenance_after'),
                CmsTables::flag('undone', false),
                Column::editor()->setUnquotedName('created_by')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(Index::editor()->setUnquotedName('idx_cms_content_step_content')->setUnquotedColumnNames('content_kind', 'content_id', 'locale')->create())
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($table)->create();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function stored(array $row): StoredStep
    {
        return new StoredStep(
            (int) $row['id'],
            (string) $row['action'],
            null === $row['section'] ? null : (string) $row['section'],
            null === $row['document_before'] ? null : (string) $row['document_before'],
            null === $row['provenance_before'] ? null : (string) $row['provenance_before'],
            null === $row['document_after'] ? null : (string) $row['document_after'],
            null === $row['provenance_after'] ? null : (string) $row['provenance_after'],
            1 === (int) $row['undone'],
            null === $row['created_by'] ? null : (int) $row['created_by'],
            null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
            null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at']),
        );
    }
}

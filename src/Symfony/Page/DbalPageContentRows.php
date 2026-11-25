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
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\StaleDraftException;
use OpenStudio\CmsBundle\Page\Storage\ImportedPageContent;
use OpenStudio\CmsBundle\Page\Storage\NewPageContent;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The content of the pages in `cms_page_content`, the table of `Config/TheliaMain.sql`. Text is stored as it is given:
 * the connection carries four-byte characters.
 */
final readonly class DbalPageContentRows implements PageContentRows
{
    public const string TABLE = 'cms_page_content';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function find(int $pageId, string $locale): ?StoredPageContent
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, page_id, locale, draft_document, draft_html, published_document, published_html, published_at, draft_updated_by,'
            .' draft_version, draft_provenance, published_provenance, translated_from, source_fingerprint, created_at, updated_at'
            .' FROM '.self::TABLE.' WHERE page_id = ? AND locale = ?',
            [$pageId, $locale],
        );

        if (false === $row) {
            return null;
        }

        $text = static fn (mixed $value): ?string => null === $value ? null : (string) $value;
        $date = static fn (mixed $value): ?\DateTimeImmutable => null === $value ? null : StoredTime::read((string) $value);

        return new StoredPageContent(
            (int) $row['id'],
            (int) $row['page_id'],
            (string) $row['locale'],
            $text($row['draft_document']),
            $text($row['draft_html']),
            $text($row['published_document']),
            $text($row['published_html']),
            $date($row['published_at']),
            null === $row['draft_updated_by'] ? null : (int) $row['draft_updated_by'],
            (int) $row['draft_version'],
            $text($row['draft_provenance']),
            $text($row['published_provenance']),
            $text($row['translated_from']),
            $text($row['source_fingerprint']),
            $date($row['created_at']),
            $date($row['updated_at']),
        );
    }

    public function isPublished(int $pageId, string $locale): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT 1 FROM '.self::TABLE.' WHERE page_id = ? AND locale = ? AND published_at IS NOT NULL AND published_html IS NOT NULL LIMIT 1',
            [$pageId, $locale],
        );
    }

    public function publishedAmong(array $pageIds, string $locale): array
    {
        if ([] === $pageIds) {
            return [];
        }

        return array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT page_id FROM '.self::TABLE.' WHERE page_id IN (?) AND locale = ? AND published_at IS NOT NULL ORDER BY page_id',
            [array_values(array_unique($pageIds)), $locale],
            [ArrayParameterType::INTEGER, ParameterType::STRING],
        ));
    }

    public function publishedLocales(int $pageId): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT locale FROM '.self::TABLE.' WHERE page_id = ? AND published_at IS NOT NULL ORDER BY locale',
            [$pageId],
        ));
    }

    public function publishedHtmlOfKind(string $locale, int $model, string $kind): ?string
    {
        $html = $this->connection->fetchOne(
            'SELECT c.published_html FROM '.self::TABLE.' c INNER JOIN '.DbalPageRows::TABLE.' p ON p.id = c.page_id'
            .' WHERE c.locale = ? AND c.published_at IS NOT NULL AND p.model = ? AND p.content_kind = ? AND p.deleted_at IS NULL'
            .' ORDER BY c.page_id LIMIT 1',
            [$locale, $model, $kind],
        );

        return \is_string($html) ? $html : null;
    }

    public function locales(int $pageId): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn('SELECT locale FROM '.self::TABLE.' WHERE page_id = ? ORDER BY id', [$pageId]));
    }

    public function localesWithDraft(int $pageId, array $wanted): array
    {
        return $this->localesWhere($pageId, 'draft_document IS NOT NULL', $wanted);
    }

    public function localesWithPublishedDocument(int $pageId, array $wanted): array
    {
        return $this->localesWhere($pageId, 'published_document IS NOT NULL', $wanted);
    }

    public function ensure(int $pageId, string $locale): void
    {
        $now = StoredTime::now();

        $this->connection->executeStatement(
            'INSERT INTO '.self::TABLE.' (page_id, locale, created_at, updated_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE page_id = page_id',
            [$pageId, $locale, $now, $now],
        );
    }

    public function create(NewPageContent $content): void
    {
        $now = StoredTime::now();

        $this->connection->insert(self::TABLE, [
            'page_id' => $content->pageId,
            'locale' => $content->locale,
            'draft_document' => $content->draftDocument,
            'draft_html' => $content->draftHtml,
            'draft_provenance' => $content->draftProvenance,
            'draft_updated_by' => $content->draftUpdatedBy,
            'translated_from' => $content->translatedFrom,
            'source_fingerprint' => $content->sourceFingerprint,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function claimDraft(int $pageId, string $locale, ?int $readVersion): int
    {
        // The row is found without a lock and locked by its key: a lock on the missing row of a unique index would block the writers that create it.
        $id = $this->connection->fetchOne('SELECT id FROM '.self::TABLE.' WHERE page_id = ? AND locale = ?', [$pageId, $locale]);
        $current = ['draft_version' => 0, 'draft_updated_by' => null, 'updated_at' => null];

        if (false !== $id) {
            $row = $this->connection->fetchAssociative('SELECT draft_version, draft_updated_by, updated_at FROM '.self::TABLE.' WHERE id = ? FOR UPDATE', [$id]);
            $current = \is_array($row) ? $row : $current;
        }

        $version = (int) $current['draft_version'];

        if (null !== $readVersion && $readVersion !== $version) {
            throw new StaleDraftException($readVersion, $version, null === $current['draft_updated_by'] ? null : (int) $current['draft_updated_by'], null === $current['updated_at'] ? null : StoredTime::read((string) $current['updated_at']));
        }

        return $version;
    }

    public function saveDraft(int $pageId, string $locale, string $document, string $html, ?int $updatedBy, ?string $provenance, int $version): void
    {
        $now = StoredTime::now();

        $this->connection->executeStatement(
            'INSERT INTO '.self::TABLE.' (page_id, locale, draft_document, draft_html, draft_updated_by, draft_provenance, draft_version, created_at, updated_at)'
            .' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            .' ON DUPLICATE KEY UPDATE draft_document = VALUES(draft_document), draft_html = VALUES(draft_html), draft_updated_by = VALUES(draft_updated_by),'
            .' draft_version = VALUES(draft_version), draft_provenance = COALESCE(VALUES(draft_provenance), draft_provenance), updated_at = VALUES(updated_at)',
            [$pageId, $locale, $document, $html, $updatedBy, $provenance, $version, $now, $now],
        );
    }

    public function rewriteDraftHtml(int $pageId, string $locale, string $html): void
    {
        $this->connection->update(self::TABLE, ['draft_html' => $html, 'updated_at' => StoredTime::now()], ['page_id' => $pageId, 'locale' => $locale]);
    }

    public function replaceDraftProvenance(int $pageId, string $locale, ?string $provenance): void
    {
        $held = $this->connection->fetchAssociative('SELECT draft_provenance FROM '.self::TABLE.' WHERE page_id = ? AND locale = ?', [$pageId, $locale]);

        if (false === $held || ($held['draft_provenance'] ?? null) === $provenance) {
            return;
        }

        $this->connection->update(self::TABLE, ['draft_provenance' => $provenance, 'updated_at' => StoredTime::now()], ['page_id' => $pageId, 'locale' => $locale]);
    }

    public function removeProvenance(int $pageId, string $locale): void
    {
        $this->connection->executeStatement(
            'UPDATE '.self::TABLE.' SET draft_provenance = NULL, published_provenance = NULL, updated_at = ?'
            .' WHERE page_id = ? AND locale = ? AND (draft_provenance IS NOT NULL OR published_provenance IS NOT NULL)',
            [StoredTime::now(), $pageId, $locale],
        );
    }

    public function publish(int $pageId, string $locale, ContentSnapshot $snapshot): void
    {
        // One instant for both columns: a second turning between two reads of the clock would date the edit after the publication.
        $now = StoredTime::now();

        $this->connection->executeStatement(
            'INSERT INTO '.self::TABLE.' (page_id, locale, published_document, published_html, published_provenance, published_at, created_at, updated_at)'
            .' VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            .' ON DUPLICATE KEY UPDATE published_document = VALUES(published_document), published_html = VALUES(published_html),'
            .' published_provenance = VALUES(published_provenance), published_at = VALUES(published_at), updated_at = VALUES(updated_at)',
            [$pageId, $locale, $snapshot->document, $snapshot->html, $snapshot->provenance, $now, $now, $now],
        );
    }

    public function rewritePublishedHtml(int $pageId, string $locale, string $html): void
    {
        $this->connection->update(self::TABLE, ['published_html' => $html], ['page_id' => $pageId, 'locale' => $locale]);
    }

    public function followSource(int $pageId, string $locale, string $sourceLocale, string $fingerprint): void
    {
        $this->connection->update(self::TABLE, ['translated_from' => $sourceLocale, 'source_fingerprint' => $fingerprint], ['page_id' => $pageId, 'locale' => $locale]);
    }

    public function overwrite(int $pageId, string $locale, ImportedPageContent $content): void
    {
        $now = StoredTime::now();
        $published = null === $content->publishedAt ? null : StoredTime::of($content->publishedAt);
        $updated = StoredTime::of($content->updatedAt);

        $this->connection->executeStatement(
            'INSERT INTO '.self::TABLE.' (page_id, locale, draft_document, draft_html, draft_provenance, draft_version, published_document, published_html,'
            .' published_provenance, published_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?)'
            .' ON DUPLICATE KEY UPDATE draft_document = VALUES(draft_document), draft_html = VALUES(draft_html), draft_provenance = VALUES(draft_provenance),'
            .' draft_version = draft_version + 1, published_document = VALUES(published_document), published_html = VALUES(published_html),'
            .' published_provenance = VALUES(published_provenance), published_at = VALUES(published_at), updated_at = VALUES(updated_at)',
            [
                $pageId, $locale, $content->draftDocument, $content->draftHtml, $content->draftProvenance, $content->publishedDocument, $content->publishedHtml,
                $content->publishedProvenance, $published, $now, $updated,
            ],
        );
    }

    public function takeOffline(int $pageId, string $locale): void
    {
        $this->connection->executeStatement(
            'UPDATE '.self::TABLE.' SET published_at = NULL, published_document = NULL, published_html = NULL, published_provenance = NULL, updated_at = ?'
            .' WHERE page_id = ? AND locale = ?'
            .' AND (published_at IS NOT NULL OR published_document IS NOT NULL OR published_html IS NOT NULL OR published_provenance IS NOT NULL)',
            [StoredTime::now(), $pageId, $locale],
        );
    }

    /**
     * @param list<string> $wanted
     *
     * @return list<string>
     */
    private function localesWhere(int $pageId, string $condition, array $wanted): array
    {
        $sql = 'SELECT locale FROM '.self::TABLE.' WHERE page_id = ? AND '.$condition;
        $bindings = [$pageId];

        if ([] !== $wanted) {
            $sql .= ' AND locale IN ('.implode(', ', array_fill(0, \count($wanted), '?')).')';
            $bindings = [...$bindings, ...$wanted];
        }

        return array_map('strval', $this->connection->fetchFirstColumn($sql.' ORDER BY id', $bindings));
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
                $text('draft_document'),
                $text('draft_html'),
                $text('published_document'),
                $text('published_html'),
                CmsTables::timestamp('published_at'),
                Column::editor()->setUnquotedName('draft_updated_by')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('draft_version')->setTypeName(Types::INTEGER)->setDefaultValue(0)->create(),
                $text('draft_provenance'),
                $text('published_provenance'),
                Column::editor()->setUnquotedName('translated_from')->setTypeName(Types::STRING)->setLength(5)->setNotNull(false)->create(),
                $text('source_fingerprint'),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('unq_cms_page_content_page_locale')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('page_id', 'locale')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_cms_page_content_page')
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
}

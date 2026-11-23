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
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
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

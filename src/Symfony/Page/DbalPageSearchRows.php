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
use OpenStudio\CmsBundle\Page\Storage\PageSearchHit;
use OpenStudio\CmsBundle\Page\Storage\PageSearchHits;
use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The search of the site on a Symfony application: `MATCH ... AGAINST` over `cms_page_search`, the table of
 * `Config/TheliaMain.sql` with the FULLTEXT index Thelia makes at activation. Text is stored as it is given.
 */
final readonly class DbalPageSearchRows implements PageSearchRows
{
    public const string TABLE = 'cms_page_search';

    public const string INDEX = 'ft_cms_page_search_content';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function search(string $expression, string $locale, \DateTimeInterface $now, int $limit, int $offset): PageSearchHits
    {
        $bound = StoredTime::of($now);

        $from = ' FROM '.self::TABLE.' s'
            .' INNER JOIN '.DbalPageRows::TABLE.' p ON p.id = s.page_id'
            .' INNER JOIN '.DbalPageContentRows::TABLE.' c ON c.page_id = s.page_id AND c.locale = s.locale'
            .' LEFT JOIN '.DbalPageRows::TEXTS.' i ON i.id = s.page_id AND i.locale = s.locale'
            .' WHERE s.locale = ? AND MATCH (s.content) AGAINST (? IN BOOLEAN MODE)'
            .' AND p.deleted_at IS NULL AND p.visible = 1 AND p.model = 0'
            .' AND (p.publish_at IS NULL OR p.publish_at <= ?) AND (p.unpublish_at IS NULL OR p.unpublish_at > ?)'
            .' AND c.published_at IS NOT NULL AND c.published_html IS NOT NULL AND COALESCE(i.noindex, 0) = 0';
        $filter = [$locale, $expression, $bound, $bound];

        $total = (int) $this->connection->fetchOne('SELECT COUNT(*)'.$from, $filter);

        if (0 === $total) {
            return new PageSearchHits(0, []);
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.page_id, i.title, s.content, MATCH (s.content) AGAINST (? IN BOOLEAN MODE) AS score'
            .$from.' ORDER BY score DESC, i.title ASC, s.page_id ASC LIMIT '.max(0, $limit).' OFFSET '.max(0, $offset),
            [$expression, ...$filter],
        );

        return new PageSearchHits($total, array_map(
            static fn (array $row): PageSearchHit => new PageSearchHit((int) $row['page_id'], (string) ($row['title'] ?? ''), (string) $row['content']),
            $rows,
        ));
    }

    public function remove(int $pageId): void
    {
        $this->connection->executeStatement('DELETE FROM '.self::TABLE.' WHERE page_id = ?', [$pageId]);
    }

    public function index(int $pageId, string $locale, string $text): void
    {
        $this->connection->executeStatement(
            'INSERT INTO '.self::TABLE.' (page_id, locale, content) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE content = VALUES(content)',
            [$pageId, $locale, $text],
        );
    }

    public function textOf(int $pageId, string $locale): ?string
    {
        $text = $this->connection->fetchOne('SELECT content FROM '.self::TABLE.' WHERE page_id = ? AND locale = ?', [$pageId, $locale]);

        return \is_string($text) ? $text : null;
    }

    /**
     * The table, as `Config/TheliaMain.sql` makes it, the key to `cms_page` included, and the FULLTEXT index on the
     * text that Thelia makes when the module is activated (it is not in that file).
     */
    public static function withTable(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $table = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('page_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('locale')->setTypeName(Types::STRING)->setLength(5)->create(),
                Column::editor()->setUnquotedName('content')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('unq_cms_page_search_page_locale')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('page_id', 'locale')->create(),
                Index::editor()->setUnquotedName(self::INDEX)->setType(IndexType::FULLTEXT)->setUnquotedColumnNames('content')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_cms_page_search_page')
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

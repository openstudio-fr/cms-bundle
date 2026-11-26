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
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Page\Storage\IndexablePageLocale;
use OpenStudio\CmsBundle\Page\Storage\ListedPage;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\NextScheduledDates;
use OpenStudio\CmsBundle\Page\Storage\PageListingFilter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSettings;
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

    private const string PAGE_COLUMNS = 'id, parent, position, visible, page_type, model, content_kind, title_band, fields, image_id, tag_id,'
        .' publish_at, unpublish_at, deleted_at, created_by, updated_by, created_at, updated_at';

    public function find(int $id): ?StoredPage
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::PAGE_COLUMNS.' FROM '.self::TABLE.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->page($row);
    }

    public function findMany(array $ids, ?string $orderedByTitleIn = null): array
    {
        $ids = array_values(array_unique($ids));

        if ([] === $ids) {
            return [];
        }

        $rows = null === $orderedByTitleIn
            ? $this->connection->fetchAllAssociative(
                'SELECT '.self::PAGE_COLUMNS.' FROM '.self::TABLE.' WHERE id IN (?) ORDER BY id',
                [$ids],
                [ArrayParameterType::INTEGER],
            )
            : $this->connection->fetchAllAssociative(
                'SELECT '.preg_replace('/\b(\w+)\b/', 'p.$1', self::PAGE_COLUMNS).' FROM '.self::TABLE.' p LEFT JOIN '.self::TEXTS.' i ON i.id = p.id AND i.locale = ?'
                .' WHERE p.id IN (?) ORDER BY i.title, p.id',
                [$orderedByTitleIn, $ids],
                [ParameterType::STRING, ArrayParameterType::INTEGER],
            );

        $pages = [];

        foreach ($rows as $row) {
            $page = $this->page($row);
            $pages[$page->id] = $page;
        }

        return $pages;
    }

    public function titlesIn(array $ids, string $locale): array
    {
        $ids = array_values(array_unique($ids));

        if ([] === $ids) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT p.id, i.title FROM '.self::TABLE.' p LEFT JOIN '.self::TEXTS.' i ON i.id = p.id AND i.locale = ? WHERE p.id IN (?) ORDER BY p.id',
            [$locale, $ids],
            [ParameterType::STRING, ArrayParameterType::INTEGER],
        );

        $titles = [];

        foreach ($rows as $row) {
            $titles[(int) $row['id']] = self::text($row['title']);
        }

        return $titles;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function page(array $row): StoredPage
    {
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

    public function publishedListing(string $locale, PageListingFilter $filter = new PageListingFilter()): array
    {
        if ([] === $filter->ids) {
            return [];
        }

        $where = ['p.deleted_at IS NULL', 'p.visible = 1', 'p.model = 0', 'c.published_at IS NOT NULL', 'c.published_html IS NOT NULL'];
        $parameters = [$locale, $locale];
        $types = [];

        if (null !== $filter->pageType) {
            $where[] = 'p.page_type = ?';
            $parameters[] = $filter->pageType;
        }

        if (null !== $filter->tagId) {
            $where[] = 'p.tag_id = ?';
            $parameters[] = $filter->tagId;
        }

        if (null !== $filter->ids) {
            $where[] = 'p.id IN ('.implode(',', array_map(intval(...), $filter->ids)).')';
        }

        if (null !== $filter->titleContains) {
            $where[] = 'i.title LIKE ?';
            $parameters[] = '%'.addcslashes($filter->titleContains, '%_\\').'%';
        }

        if (null !== $filter->excludingId) {
            $where[] = 'p.id <> ?';
            $parameters[] = $filter->excludingId;
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT p.id, p.parent, p.position, p.visible, p.page_type, p.model, p.content_kind, p.title_band, p.fields, p.image_id, p.tag_id,'
            .' p.publish_at, p.unpublish_at, p.deleted_at, p.created_by, p.updated_by, p.created_at, p.updated_at,'
            .' i.title, i.slug, i.fixed_url, i.chapo, i.description, i.meta_title, i.meta_description, i.og_title, i.og_description,'
            .' i.og_image_id, i.twitter_card, i.canonical, i.noindex, i.nofollow, i.translated_fields, c.published_at AS content_published_at'
            .' FROM '.self::TABLE.' p'
            .' INNER JOIN '.DbalPageContentRows::TABLE.' c ON c.page_id = p.id AND c.locale = ?'
            .' LEFT JOIN '.self::TEXTS.' i ON i.id = p.id AND i.locale = ?'
            .' WHERE '.implode(' AND ', $where).' ORDER BY p.id',
            $parameters,
            $types,
        );

        $listed = [];

        foreach ($rows as $row) {
            $listed[] = new ListedPage(
                new StoredPage(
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
                ),
                new StoredPageTexts(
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
                ),
                self::date($row['content_published_at']),
            );
        }

        return $listed;
    }

    public function childrenOf(array $parents, bool $inBin = true): array
    {
        if ([] === $parents) {
            return [];
        }

        return array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT id FROM '.self::TABLE.' WHERE parent IN (?)'.($inBin ? '' : ' AND deleted_at IS NULL').' ORDER BY id',
            [array_map(intval(...), $parents)],
            [ArrayParameterType::INTEGER],
        ));
    }

    public function indexableLocales(array $locales): array
    {
        if ([] === $locales) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT p.id, c.locale, c.published_at, p.publish_at, p.unpublish_at'
            .' FROM '.self::TABLE.' p'
            .' INNER JOIN '.DbalPageContentRows::TABLE.' c ON c.page_id = p.id'
            .' LEFT JOIN '.self::TEXTS.' i ON i.id = p.id AND i.locale = c.locale'
            .' WHERE p.deleted_at IS NULL AND p.visible = 1 AND p.model = 0'
            .' AND c.locale IN (?) AND c.published_at IS NOT NULL AND c.published_html IS NOT NULL'
            .' AND COALESCE(i.noindex, 0) = 0 ORDER BY p.id, c.locale',
            [$locales],
            [ArrayParameterType::STRING],
        );

        $found = [];

        foreach ($rows as $row) {
            $found[] = new IndexablePageLocale(
                (int) $row['id'],
                (string) $row['locale'],
                StoredTime::read((string) $row['published_at']),
                self::date($row['publish_at']),
                self::date($row['unpublish_at']),
            );
        }

        return $found;
    }

    public function nextScheduledDates(\DateTimeInterface $after): NextScheduledDates
    {
        $bound = StoredTime::of($after);
        $row = $this->connection->fetchAssociative(
            'SELECT MIN(CASE WHEN publish_at > ? THEN publish_at END) AS next_publication,'
            .' MIN(CASE WHEN unpublish_at > ? THEN unpublish_at END) AS next_removal'
            .' FROM '.self::TABLE.' WHERE deleted_at IS NULL AND visible = 1 AND model = 0',
            [$bound, $bound],
        );

        return false === $row
            ? new NextScheduledDates(null, null)
            : new NextScheduledDates(self::date($row['next_publication']), self::date($row['next_removal']));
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

    public function count(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.self::TABLE);
    }

    public function ordinaryChildrenOf(int $parent): array
    {
        return array_map($this->page(...), $this->connection->fetchAllAssociative(
            'SELECT '.self::PAGE_COLUMNS.' FROM '.self::TABLE.' WHERE parent = ? AND deleted_at IS NULL AND model = 0 ORDER BY position, id',
            [$parent],
        ));
    }

    public function binnedBefore(\DateTimeInterface $cutoff): array
    {
        return array_map($this->page(...), $this->connection->fetchAllAssociative(
            'SELECT '.self::PAGE_COLUMNS.' FROM '.self::TABLE.' WHERE deleted_at < ? ORDER BY deleted_at, id',
            [StoredTime::of($cutoff)],
        ));
    }

    public function textsOfPages(array $ids): array
    {
        $ids = array_values(array_unique($ids));

        if ([] === $ids) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, locale, title, slug, fixed_url, chapo, description, meta_title, meta_description, og_title, og_description, og_image_id,'
            .' twitter_card, canonical, noindex, nofollow, translated_fields FROM '.self::TEXTS.' WHERE id IN (?) ORDER BY id, locale',
            [$ids],
            [ArrayParameterType::INTEGER],
        );

        $texts = [];

        foreach ($rows as $row) {
            $locale = (string) $row['locale'];
            $texts[(int) $row['id']][$locale] = new StoredPageTexts(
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

        return $texts;
    }

    public function inTreeOrder(): array
    {
        return array_map($this->page(...), $this->connection->fetchAllAssociative(
            'SELECT '.self::PAGE_COLUMNS.' FROM '.self::TABLE.' WHERE deleted_at IS NULL ORDER BY parent, position, id',
        ));
    }

    public function showing(array $imageIds): array
    {
        $imageIds = array_values(array_unique($imageIds));

        if ([] === $imageIds) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, image_id FROM '.self::TABLE.' WHERE deleted_at IS NULL AND image_id IN (?) ORDER BY id',
            [$imageIds],
            [ArrayParameterType::INTEGER],
        );

        $pages = [];

        foreach ($rows as $row) {
            $pages[(int) $row['id']] = (int) $row['image_id'];
        }

        return $pages;
    }

    public function modelsOf(string $pageType): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM '.self::TABLE.' WHERE page_type = ? AND model = 1 ORDER BY id', [$pageType]));
    }

    public function idsOutOfTheBin(array $only = [], ?int $model = null, ?int $exceptModel = null): array
    {
        $where = ['deleted_at IS NULL'];
        $parameters = [];

        if ([] !== $only) {
            $where[] = 'id IN ('.implode(', ', array_fill(0, \count($only), '?')).')';
            array_push($parameters, ...$only);
        }

        if (null !== $model) {
            $where[] = 'model = ?';
            $parameters[] = $model;
        }

        if (null !== $exceptModel) {
            $where[] = 'model <> ?';
            $parameters[] = $exceptModel;
        }

        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM '.self::TABLE.' WHERE '.implode(' AND ', $where).' ORDER BY id', $parameters));
    }

    public function ofKind(string $kind, bool $inBin = false): array
    {
        return array_map($this->page(...), $this->connection->fetchAllAssociative(
            'SELECT '.self::PAGE_COLUMNS.' FROM '.self::TABLE.' WHERE model = 2 AND content_kind = ? AND deleted_at IS '.($inBin ? 'NOT NULL ORDER BY deleted_at DESC, id DESC' : 'NULL ORDER BY id'),
            [$kind],
        ));
    }

    public function create(NewPage $page): int
    {
        $now = StoredTime::now();
        $this->connection->insert(self::TABLE, [
            'parent' => $page->parent,
            'position' => $page->position,
            'visible' => $page->visible,
            'page_type' => $page->pageType,
            'model' => $page->model,
            'content_kind' => $page->contentKind,
            'title_band' => $page->titleBand,
            'fields' => $page->fields,
            'image_id' => $page->imageId,
            'tag_id' => $page->tagId,
            'publish_at' => self::stored($page->publishAt),
            'unpublish_at' => self::stored($page->unpublishAt),
            'created_by' => $page->createdBy,
            'updated_by' => $page->createdBy,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    public function saveSettings(int $id, PageSettings $settings): void
    {
        $this->connection->update(self::TABLE, [
            'parent' => $settings->parent,
            'page_type' => $settings->pageType,
            'visible' => $settings->visible,
            'title_band' => $settings->titleBand,
            'fields' => $settings->fields,
            'image_id' => $settings->imageId,
            'tag_id' => $settings->tagId,
            'publish_at' => self::stored($settings->publishAt),
            'unpublish_at' => self::stored($settings->unpublishAt),
            'updated_by' => $settings->changedBy,
            'updated_at' => StoredTime::now(),
        ], ['id' => $id]);
    }

    public function overwrite(int $id, NewPage $values, ?int $changedBy): void
    {
        $this->connection->update(self::TABLE, [
            'parent' => $values->parent,
            'position' => $values->position,
            'visible' => $values->visible,
            'page_type' => $values->pageType,
            'model' => $values->model,
            'content_kind' => $values->contentKind,
            'title_band' => $values->titleBand,
            'fields' => $values->fields,
            'image_id' => $values->imageId,
            'tag_id' => $values->tagId,
            'publish_at' => self::stored($values->publishAt),
            'unpublish_at' => self::stored($values->unpublishAt),
            'updated_by' => $changedBy,
            'updated_at' => StoredTime::now(),
        ], ['id' => $id]);
    }

    public function writeFields(int $id, ?string $fields, ?int $changedBy): void
    {
        $this->connection->update(self::TABLE, ['fields' => $fields, 'updated_by' => $changedBy, 'updated_at' => StoredTime::now()], ['id' => $id]);
    }

    public function writeTexts(int $id, StoredPageTexts $texts, ?int $changedBy): void
    {
        $this->connection->executeStatement(
            'INSERT INTO '.self::TEXTS.' (id, locale, title, slug, fixed_url, chapo, description, meta_title, meta_description, og_title, og_description, og_image_id, twitter_card, canonical, noindex, nofollow, translated_fields)'
            .' SELECT id, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ? FROM '.self::TABLE.' WHERE id = ?'
            .' ON DUPLICATE KEY UPDATE title = VALUES(title), slug = VALUES(slug), fixed_url = VALUES(fixed_url), chapo = VALUES(chapo), description = VALUES(description),'
            .' meta_title = VALUES(meta_title), meta_description = VALUES(meta_description), og_title = VALUES(og_title), og_description = VALUES(og_description),'
            .' og_image_id = VALUES(og_image_id), twitter_card = VALUES(twitter_card), canonical = VALUES(canonical), noindex = VALUES(noindex),'
            .' nofollow = VALUES(nofollow), translated_fields = VALUES(translated_fields)',
            [
                $texts->locale, $texts->title, $texts->slug, $texts->fixedUrl, $texts->chapo, $texts->description, $texts->metaTitle, $texts->metaDescription,
                $texts->ogTitle, $texts->ogDescription, $texts->ogImageId, $texts->twitterCard, $texts->canonical, $texts->noindex, $texts->nofollow,
                $texts->translatedFields, $id,
            ],
        );
        $this->connection->update(self::TABLE, ['updated_by' => $changedBy, 'updated_at' => StoredTime::now()], ['id' => $id]);
    }

    public function writeSlug(int $id, string $locale, string $slug): void
    {
        $this->connection->executeStatement(
            'INSERT INTO '.self::TEXTS.' (id, locale, slug) SELECT id, ?, ? FROM '.self::TABLE.' WHERE id = ? ON DUPLICATE KEY UPDATE slug = VALUES(slug)',
            [$locale, $slug, $id],
        );
    }

    public function arrange(array $places, ?int $changedBy): void
    {
        $now = StoredTime::now();

        foreach ($places as $place) {
            $this->connection->update(self::TABLE, ['parent' => $place->parent, 'position' => $place->position, 'updated_by' => $changedBy, 'updated_at' => $now], ['id' => $place->pageId]);
        }
    }

    public function setVisibility(array $ids, bool $visible, ?int $changedBy): void
    {
        $this->ofPages('visible = ?, updated_by = ?, updated_at = ?', [$visible ? 1 : 0, $changedBy, StoredTime::now()], $ids);
    }

    public function setTag(array $ids, ?int $tagId, ?int $changedBy): void
    {
        $this->ofPages('tag_id = ?, updated_by = ?, updated_at = ?', [$tagId, $changedBy, StoredTime::now()], $ids);
    }

    public function moveToBin(array $ids, ?int $changedBy): void
    {
        $now = StoredTime::now();
        $this->ofPages('deleted_at = ?, updated_by = ?, updated_at = ?', [$now, $changedBy, $now], $ids);
    }

    public function restore(array $ids, ?int $changedBy): void
    {
        $this->ofPages('deleted_at = NULL, updated_by = ?, updated_at = ?', [$changedBy, StoredTime::now()], $ids);
    }

    public function purge(array $ids): void
    {
        if ([] === $ids) {
            return;
        }

        $this->connection->executeStatement('DELETE FROM '.self::TABLE.' WHERE id IN (?)', [array_map(intval(...), $ids)], [ArrayParameterType::INTEGER]);
    }

    public function signAs(array $ids, ?int $changedBy): void
    {
        $this->ofPages('updated_by = ?', [$changedBy], $ids);
    }

    /**
     * @param list<int|string|null> $bindings
     * @param list<int>             $ids
     */
    private function ofPages(string $set, array $bindings, array $ids): void
    {
        if ([] === $ids) {
            return;
        }

        $this->connection->executeStatement(
            'UPDATE '.self::TABLE.' SET '.$set.' WHERE id IN ('.implode(',', array_map(intval(...), $ids)).')',
            $bindings,
        );
    }

    private static function stored(?\DateTimeInterface $date): ?string
    {
        return null === $date ? null : StoredTime::of($date);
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

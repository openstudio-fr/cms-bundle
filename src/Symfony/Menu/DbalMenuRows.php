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

namespace OpenStudio\CmsBundle\Symfony\Menu;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuLocaleTakenException;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenu;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenuEntry;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The menus in `cms_menu`, `cms_menu_i18n`, `cms_menu_item` and
 * `cms_menu_item_i18n`, the tables of `Config/TheliaMain.sql`. Text is stored as
 * it is given: the connection carries four-byte characters.
 */
final readonly class DbalMenuRows implements MenuRows
{
    public const string TABLE = 'cms_menu';

    public const string TITLES = 'cms_menu_i18n';

    public const string ENTRIES = 'cms_menu_item';

    public const string LABELS = 'cms_menu_item_i18n';

    private const string ENTRY_COLUMNS = 'id, menu_id, parent, position, target_type, target_id, url, open_new_tab, visible, created_at, updated_at';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function menu(int $menuId): ?StoredMenu
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.self::TABLE.' WHERE id = ?', [$menuId]);

        return false === $row ? null : $this->menus([$row])[0];
    }

    public function menuOf(string $code, string $menuLocale): ?StoredMenu
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.self::TABLE.' WHERE code = ? AND menu_locale = ?', [$code, $menuLocale]);

        return false === $row ? null : $this->menus([$row])[0];
    }

    public function servedMenu(string $code, string $locale): ?StoredMenu
    {
        // '' sorts before any locale, so the detached row comes first.
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM '.self::TABLE.' WHERE code = ? AND menu_locale IN (?, ?) ORDER BY menu_locale DESC LIMIT 1',
            [$code, $locale, StoredMenu::SHARED],
        );

        return false === $row ? null : $this->menus([$row])[0];
    }

    public function sharedMenus(): array
    {
        return $this->menus($this->connection->fetchAllAssociative('SELECT * FROM '.self::TABLE.' WHERE menu_locale = ? ORDER BY code', [StoredMenu::SHARED]));
    }

    public function allMenus(): array
    {
        return $this->menus($this->connection->fetchAllAssociative('SELECT * FROM '.self::TABLE.' ORDER BY menu_locale, id'));
    }

    public function detachedLocales(string $code): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT menu_locale FROM '.self::TABLE.' WHERE code = ? AND menu_locale <> ? ORDER BY menu_locale',
            [$code, StoredMenu::SHARED],
        ));
    }

    public function codeTaken(string $code): bool
    {
        return false !== $this->connection->fetchOne('SELECT 1 FROM '.self::TABLE.' WHERE code = ? LIMIT 1', [$code]);
    }

    public function existingIds(array $menuIds): array
    {
        if ([] === $menuIds) {
            return [];
        }

        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM '.self::TABLE.' WHERE id IN (?) ORDER BY id', [$menuIds], [ArrayParameterType::INTEGER]));
    }

    public function addMenu(string $code, string $menuLocale, bool $visible, array $titles = []): int
    {
        $now = StoredTime::now();

        try {
            return $this->connection->transactional(static function (Connection $connection) use ($code, $menuLocale, $visible, $titles, $now): int {
                $connection->insert(self::TABLE, [
                    'code' => $code,
                    'menu_locale' => $menuLocale,
                    'visible' => $visible ? 1 : 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $id = (int) $connection->lastInsertId();

                foreach ($titles as $locale => $title) {
                    $connection->insert(self::TITLES, ['id' => $id, 'locale' => (string) $locale, 'title' => $title]);
                }

                return $id;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->taken($code, $menuLocale, $exception);
        }
    }

    public function changeMenu(int $menuId, string $code, bool $visible, array $titles): void
    {
        $now = StoredTime::now();

        try {
            $this->connection->transactional(static function (Connection $connection) use ($menuId, $code, $visible, $titles, $now): void {
                $connection->executeStatement(
                    'UPDATE '.self::TABLE.' SET code = ?, visible = ?, updated_at = ? WHERE id = ?',
                    [$code, $visible ? 1 : 0, $now, $menuId],
                );

                foreach ($titles as $locale => $title) {
                    // INSERT … SELECT: no row of text without its menu.
                    $connection->executeStatement(
                        'INSERT INTO '.self::TITLES.' (id, locale, title) SELECT id, ?, ? FROM '.self::TABLE.' WHERE id = ?'
                        .' ON DUPLICATE KEY UPDATE title = VALUES(title)',
                        [(string) $locale, $title, $menuId],
                    );
                }
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->taken($code, '', $exception);
        }
    }

    public function renameDetached(string $from, string $to): void
    {
        try {
            $this->connection->executeStatement(
                'UPDATE '.self::TABLE.' SET code = ?, updated_at = ? WHERE code = ? AND menu_locale <> ?',
                [$to, StoredTime::now(), $from, StoredMenu::SHARED],
            );
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->taken($to, '', $exception);
        }
    }

    public function deleteMenu(int $menuId): void
    {
        // The entries and the texts go by the keys, as in Thelia.
        $this->connection->delete(self::TABLE, ['id' => $menuId]);
    }

    public function deleteDetached(string $code): void
    {
        $this->connection->executeStatement('DELETE FROM '.self::TABLE.' WHERE code = ? AND menu_locale <> ?', [$code, StoredMenu::SHARED]);
    }

    public function entries(int $menuId): array
    {
        return $this->entriesOf($this->connection->fetchAllAssociative(
            'SELECT '.self::ENTRY_COLUMNS.' FROM '.self::ENTRIES.' WHERE menu_id = ? ORDER BY position, id',
            [$menuId],
        ));
    }

    public function entry(int $menuId, int $entryId): ?StoredMenuEntry
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::ENTRY_COLUMNS.' FROM '.self::ENTRIES.' WHERE menu_id = ? AND id = ?',
            [$menuId, $entryId],
        );

        return false === $row ? null : $this->entriesOf([$row])[0];
    }

    public function entryCount(int $menuId): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.self::ENTRIES.' WHERE menu_id = ?', [$menuId]);
    }

    public function linksTo(string $targetType, ?array $targetIds = null): bool
    {
        if ([] === $targetIds) {
            return false;
        }

        $found = null === $targetIds
            ? $this->connection->fetchOne('SELECT 1 FROM '.self::ENTRIES.' WHERE target_type = ? LIMIT 1', [$targetType])
            : $this->connection->fetchOne(
                'SELECT 1 FROM '.self::ENTRIES.' WHERE target_type = ? AND target_id IN (?) LIMIT 1',
                [$targetType, $targetIds],
                [1 => ArrayParameterType::INTEGER],
            );

        return false !== $found;
    }

    public function addEntry(int $menuId, MenuEntryValues $values, array $labels = []): int
    {
        $now = StoredTime::now();

        return $this->connection->transactional(function (Connection $connection) use ($menuId, $values, $labels, $now): int {
            $connection->insert(self::ENTRIES, [
                'menu_id' => $menuId,
                'parent' => $values->parent,
                'position' => $values->position,
                'target_type' => $values->targetType,
                'target_id' => $values->targetId,
                'url' => $values->url,
                'open_new_tab' => $values->openNewTab ? 1 : 0,
                'visible' => $values->visible ? 1 : 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $id = (int) $connection->lastInsertId();

            foreach ($labels as $locale => $label) {
                $connection->insert(self::LABELS, ['id' => $id, 'locale' => (string) $locale, 'label' => $label]);
            }

            return $id;
        });
    }

    public function changeEntry(int $entryId, MenuEntryValues $values): void
    {
        $this->connection->executeStatement(
            'UPDATE '.self::ENTRIES.' SET parent = ?, position = ?, target_type = ?, target_id = ?, url = ?, open_new_tab = ?, visible = ?, updated_at = ? WHERE id = ?',
            [$values->parent, $values->position, $values->targetType, $values->targetId, $values->url, $values->openNewTab ? 1 : 0, $values->visible ? 1 : 0, StoredTime::now(), $entryId],
        );
    }

    public function labelEntry(int $entryId, string $locale, ?string $label): void
    {
        // INSERT … SELECT: no row of text without its entry.
        $this->connection->executeStatement(
            'INSERT INTO '.self::LABELS.' (id, locale, label) SELECT id, ?, ? FROM '.self::ENTRIES.' WHERE id = ?'
            .' ON DUPLICATE KEY UPDATE label = VALUES(label)',
            [$locale, $label, $entryId],
        );
    }

    public function fileUnder(int $entryId, int $parent): void
    {
        $this->connection->executeStatement('UPDATE '.self::ENTRIES.' SET parent = ?, updated_at = ? WHERE id = ?', [$parent, StoredTime::now(), $entryId]);
    }

    public function setPositions(int $menuId, array $positions): void
    {
        $now = StoredTime::now();

        foreach ($positions as $entryId => $position) {
            $this->connection->executeStatement(
                'UPDATE '.self::ENTRIES.' SET position = ?, updated_at = ? WHERE id = ? AND menu_id = ? AND position <> ?',
                [$position, $now, $entryId, $menuId, $position],
            );
        }
    }

    public function deleteEntries(int $menuId, array $entryIds): void
    {
        if ([] === $entryIds) {
            return;
        }

        $this->connection->executeStatement(
            'DELETE FROM '.self::ENTRIES.' WHERE menu_id = ? AND id IN (?)',
            [$menuId, $entryIds],
            [1 => ArrayParameterType::INTEGER],
        );
    }

    public function clearEntries(int $menuId): void
    {
        $this->connection->delete(self::ENTRIES, ['menu_id' => $menuId]);
    }

    public function deleteEntriesPointingAt(string $targetType, int $targetId): int
    {
        $entryIds = array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT id FROM '.self::ENTRIES.' WHERE target_type = ? AND target_id = ? ORDER BY id',
            [$targetType, $targetId],
        ));
        $now = StoredTime::now();

        foreach ($entryIds as $entryId) {
            // Read again: the entry above this one may have been deleted since, its children lifted onto this one's parent.
            $parent = $this->connection->fetchOne('SELECT parent FROM '.self::ENTRIES.' WHERE id = ?', [$entryId]);

            if (false === $parent) {
                continue;
            }

            $this->connection->executeStatement('UPDATE '.self::ENTRIES.' SET parent = ?, updated_at = ? WHERE parent = ?', [(int) $parent, $now, $entryId]);
            $this->connection->delete(self::ENTRIES, ['id' => $entryId]);
        }

        return \count($entryIds);
    }

    /** The four tables, added to the schema the application generates or migrates. */
    public static function withTables(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $id = static fn (): Column => Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create();
        $int = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->create();
        $intWithDefault = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setDefaultValue(0)->create();
        $locale = static fn (): Column => Column::editor()->setUnquotedName('locale')->setTypeName(Types::STRING)->setLength(5)->setDefaultValue('en_US')->create();
        $text = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create();
        $primary = static fn (string ...$columns): PrimaryKeyConstraint => PrimaryKeyConstraint::editor()->setUnquotedColumnNames(...$columns)->create();
        $cascade = static fn (string $name, string $table): ForeignKeyConstraint => ForeignKeyConstraint::editor()
            ->setUnquotedName($name)
            ->setUnquotedReferencingColumnNames('id')
            ->setUnquotedReferencedTableName($table)
            ->setUnquotedReferencedColumnNames('id')
            ->setOnDeleteAction(ReferentialAction::CASCADE)
            ->create();

        $menus = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                $id(),
                Column::editor()->setUnquotedName('code')->setTypeName(Types::STRING)->setLength(50)->create(),
                Column::editor()->setUnquotedName('menu_locale')->setTypeName(Types::STRING)->setLength(5)->setDefaultValue('')->create(),
                CmsTables::flag('visible', true),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint($primary('id'))
            ->setIndexes(
                Index::editor()->setUnquotedName('unq_cms_menu_code_locale')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('code', 'menu_locale')->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        $titles = Table::editor()
            ->setUnquotedName(self::TITLES)
            ->setColumns($int('id'), $locale(), $text('title'))
            ->setPrimaryKeyConstraint($primary('id', 'locale'))
            ->setForeignKeyConstraints($cascade('cms_menu_i18n_fk_05b691', self::TABLE))
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        $entries = Table::editor()
            ->setUnquotedName(self::ENTRIES)
            ->setColumns(
                $id(),
                $int('menu_id'),
                $intWithDefault('parent'),
                $intWithDefault('position'),
                Column::editor()->setUnquotedName('target_type')->setTypeName(Types::STRING)->setLength(20)->setDefaultValue('page')->create(),
                Column::editor()->setUnquotedName('target_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('url')->setTypeName(Types::STRING)->setLength(2048)->setNotNull(false)->create(),
                CmsTables::flag('open_new_tab', false),
                CmsTables::flag('visible', true),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint($primary('id'))
            ->setIndexes(
                Index::editor()->setUnquotedName('idx_cms_menu_item_menu_parent_position')->setUnquotedColumnNames('menu_id', 'parent', 'position')->create(),
                Index::editor()->setUnquotedName('idx_cms_menu_item_target')->setUnquotedColumnNames('target_type', 'target_id')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_cms_menu_item_menu')
                    ->setUnquotedReferencingColumnNames('menu_id')
                    ->setUnquotedReferencedTableName(self::TABLE)
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnUpdateAction(ReferentialAction::RESTRICT)
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        $labels = Table::editor()
            ->setUnquotedName(self::LABELS)
            ->setColumns($int('id'), $locale(), $text('label'))
            ->setPrimaryKeyConstraint($primary('id', 'locale'))
            ->setForeignKeyConstraints($cascade('cms_menu_item_i18n_fk_ea832f', self::ENTRIES))
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($menus)->addTable($titles)->addTable($entries)->addTable($labels)->create();
    }

    private function taken(string $code, string $menuLocale, \Throwable $cause): MenuLocaleTakenException
    {
        return new MenuLocaleTakenException(\sprintf('A menu already holds the code "%s"%s.', $code, '' === $menuLocale ? '' : ' in the language "'.$menuLocale.'"'), 0, $cause);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<StoredMenu>
     */
    private function menus(array $rows): array
    {
        $titles = [];

        if ([] !== $rows) {
            $found = $this->connection->fetchAllAssociative(
                'SELECT id, locale, title FROM '.self::TITLES.' WHERE id IN (?) ORDER BY locale',
                [array_map(static fn (array $row): int => (int) $row['id'], $rows)],
                [ArrayParameterType::INTEGER],
            );

            foreach ($found as $row) {
                $titles[(int) $row['id']][(string) $row['locale']] = null === $row['title'] ? null : (string) $row['title'];
            }
        }

        return array_map(static fn (array $row): StoredMenu => new StoredMenu(
            (int) $row['id'],
            (string) $row['code'],
            (string) $row['menu_locale'],
            1 === (int) $row['visible'],
            $titles[(int) $row['id']] ?? [],
            null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
            null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at']),
        ), $rows);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<StoredMenuEntry>
     */
    private function entriesOf(array $rows): array
    {
        $labels = [];

        if ([] !== $rows) {
            $found = $this->connection->fetchAllAssociative(
                'SELECT id, locale, label FROM '.self::LABELS.' WHERE id IN (?) ORDER BY locale',
                [array_map(static fn (array $row): int => (int) $row['id'], $rows)],
                [ArrayParameterType::INTEGER],
            );

            foreach ($found as $row) {
                $labels[(int) $row['id']][(string) $row['locale']] = null === $row['label'] ? null : (string) $row['label'];
            }
        }

        return array_map(static fn (array $row): StoredMenuEntry => new StoredMenuEntry(
            (int) $row['id'],
            (int) $row['menu_id'],
            (int) $row['parent'],
            (int) $row['position'],
            (string) $row['target_type'],
            null === $row['target_id'] ? null : (int) $row['target_id'],
            null === $row['url'] ? null : (string) $row['url'],
            1 === (int) $row['open_new_tab'],
            1 === (int) $row['visible'],
            $labels[(int) $row['id']] ?? [],
            null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
            null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at']),
        ), $rows);
    }
}

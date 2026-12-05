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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuLocaleTakenException;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenu;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenuEntry;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The menus in memory, for the unit tests of the code that reads or writes
 * them: it holds to MenuRowsContract as the adapters do.
 */
final class InMemoryMenuRows implements MenuRows
{
    private int $lastMenu = 0;

    private int $lastEntry = 0;

    /** @var array<int, array{code: string, locale: string, visible: bool, titles: array<string, ?string>, dates: array{string, string}}> */
    private array $menus = [];

    /** @var array<int, array{menu: int, values: MenuEntryValues, labels: array<string, ?string>, dates: array{string, string}}> */
    private array $entries = [];

    public function menu(int $menuId): ?StoredMenu
    {
        return isset($this->menus[$menuId]) ? $this->stored($menuId) : null;
    }

    public function menuOf(string $code, string $menuLocale): ?StoredMenu
    {
        foreach ($this->menus as $id => $menu) {
            if ($menu['code'] === $code && $menu['locale'] === $menuLocale) {
                return $this->stored($id);
            }
        }

        return null;
    }

    public function servedMenu(string $code, string $locale): ?StoredMenu
    {
        return $this->menuOf($code, $locale) ?? $this->menuOf($code, StoredMenu::SHARED);
    }

    public function sharedMenus(): array
    {
        $ids = array_keys(array_filter($this->menus, static fn (array $menu): bool => StoredMenu::SHARED === $menu['locale']));
        usort($ids, fn (int $a, int $b): int => strcmp($this->menus[$a]['code'], $this->menus[$b]['code']));

        return array_map($this->stored(...), $ids);
    }

    public function allMenus(): array
    {
        $ids = array_keys($this->menus);
        usort($ids, fn (int $a, int $b): int => GeneralCollation::compare($this->menus[$a]['locale'], $this->menus[$b]['locale']) ?: $a <=> $b);

        return array_map($this->stored(...), $ids);
    }

    public function detachedLocales(string $code): array
    {
        $locales = [];

        foreach ($this->menus as $menu) {
            if ($menu['code'] === $code && StoredMenu::SHARED !== $menu['locale']) {
                $locales[] = $menu['locale'];
            }
        }

        sort($locales);

        return $locales;
    }

    public function codeTaken(string $code): bool
    {
        foreach ($this->menus as $menu) {
            if ($menu['code'] === $code) {
                return true;
            }
        }

        return false;
    }

    public function existingIds(array $menuIds): array
    {
        $found = array_values(array_unique(array_filter($menuIds, fn (int $id): bool => isset($this->menus[$id]))));
        sort($found);

        return $found;
    }

    public function addMenu(string $code, string $menuLocale, bool $visible, array $titles = []): int
    {
        $this->assertFree($code, $menuLocale);
        $now = StoredTime::now();
        $id = ++$this->lastMenu;
        $this->menus[$id] = ['code' => $code, 'locale' => $menuLocale, 'visible' => $visible, 'titles' => $titles, 'dates' => [$now, $now]];
        ksort($this->menus[$id]['titles']);

        return $id;
    }

    public function changeMenu(int $menuId, string $code, bool $visible, array $titles): void
    {
        if (!isset($this->menus[$menuId])) {
            return;
        }

        $this->assertFree($code, $this->menus[$menuId]['locale'], $menuId);
        $menu = &$this->menus[$menuId];
        $menu['code'] = $code;
        $menu['visible'] = $visible;
        $menu['titles'] = $titles + $menu['titles'];
        ksort($menu['titles']);
        $menu['dates'][1] = StoredTime::now();
    }

    public function renameDetached(string $from, string $to): void
    {
        $ids = [];

        foreach ($this->menus as $id => $menu) {
            if ($menu['code'] === $from && StoredMenu::SHARED !== $menu['locale']) {
                $this->assertFree($to, $menu['locale'], $id);
                $ids[] = $id;
            }
        }

        foreach ($ids as $id) {
            $this->menus[$id]['code'] = $to;
            $this->menus[$id]['dates'][1] = StoredTime::now();
        }
    }

    public function deleteMenu(int $menuId): void
    {
        unset($this->menus[$menuId]);

        foreach ($this->entries as $id => $entry) {
            if ($entry['menu'] === $menuId) {
                unset($this->entries[$id]);
            }
        }
    }

    public function deleteDetached(string $code): void
    {
        foreach ($this->menus as $id => $menu) {
            if ($menu['code'] === $code && StoredMenu::SHARED !== $menu['locale']) {
                $this->deleteMenu($id);
            }
        }
    }

    public function entries(int $menuId): array
    {
        $ids = array_keys(array_filter($this->entries, static fn (array $entry): bool => $entry['menu'] === $menuId));
        usort($ids, fn (int $a, int $b): int => [$this->entries[$a]['values']->position, $a] <=> [$this->entries[$b]['values']->position, $b]);

        return array_map($this->storedEntry(...), $ids);
    }

    public function entry(int $menuId, int $entryId): ?StoredMenuEntry
    {
        return isset($this->entries[$entryId]) && $this->entries[$entryId]['menu'] === $menuId ? $this->storedEntry($entryId) : null;
    }

    public function entryCount(int $menuId): int
    {
        return \count(array_filter($this->entries, static fn (array $entry): bool => $entry['menu'] === $menuId));
    }

    public function linksTo(string $targetType, ?array $targetIds = null): bool
    {
        foreach ($this->entries as $entry) {
            if ($entry['values']->targetType === $targetType && (null === $targetIds || \in_array($entry['values']->targetId, $targetIds, true))) {
                return true;
            }
        }

        return false;
    }

    public function addEntry(int $menuId, MenuEntryValues $values, array $labels = []): int
    {
        $now = StoredTime::now();
        $id = ++$this->lastEntry;
        ksort($labels);
        $this->entries[$id] = ['menu' => $menuId, 'values' => $values, 'labels' => $labels, 'dates' => [$now, $now]];

        return $id;
    }

    public function changeEntry(int $entryId, MenuEntryValues $values): void
    {
        if (isset($this->entries[$entryId])) {
            $this->entries[$entryId]['values'] = $values;
            $this->entries[$entryId]['dates'][1] = StoredTime::now();
        }
    }

    public function labelEntry(int $entryId, string $locale, ?string $label): void
    {
        if (isset($this->entries[$entryId])) {
            $this->entries[$entryId]['labels'][$locale] = $label;
            ksort($this->entries[$entryId]['labels']);
        }
    }

    public function fileUnder(int $entryId, int $parent): void
    {
        if (isset($this->entries[$entryId])) {
            $this->reparent($entryId, $parent);
        }
    }

    public function setPositions(int $menuId, array $positions): void
    {
        foreach ($positions as $entryId => $position) {
            $entry = $this->entries[$entryId] ?? null;

            if (null === $entry || $entry['menu'] !== $menuId || $entry['values']->position === $position) {
                continue;
            }

            $values = $entry['values'];
            $this->entries[$entryId]['values'] = new MenuEntryValues($values->parent, $position, $values->targetType, $values->targetId, $values->url, $values->openNewTab, $values->visible);
            $this->entries[$entryId]['dates'][1] = StoredTime::now();
        }
    }

    public function deleteEntries(int $menuId, array $entryIds): void
    {
        foreach ($entryIds as $entryId) {
            if (($this->entries[$entryId]['menu'] ?? null) === $menuId) {
                unset($this->entries[$entryId]);
            }
        }
    }

    public function clearEntries(int $menuId): void
    {
        foreach ($this->entries as $id => $entry) {
            if ($entry['menu'] === $menuId) {
                unset($this->entries[$id]);
            }
        }
    }

    public function deleteEntriesPointingAt(string $targetType, int $targetId): int
    {
        $ids = array_keys(array_filter(
            $this->entries,
            static fn (array $entry): bool => $entry['values']->targetType === $targetType && $entry['values']->targetId === $targetId,
        ));
        sort($ids);

        foreach ($ids as $id) {
            $parent = $this->entries[$id]['values']->parent;

            foreach ($this->entries as $childId => $child) {
                if ($child['values']->parent === $id) {
                    $this->reparent($childId, $parent);
                }
            }

            unset($this->entries[$id]);
        }

        return \count($ids);
    }

    /** `created_at` and `updated_at` of a menu, as a table holds them. */
    public function menuDates(int $menuId): array
    {
        return $this->menus[$menuId]['dates'];
    }

    /** `created_at` and `updated_at` of an entry, as a table holds them. */
    public function entryDates(int $entryId): array
    {
        return $this->entries[$entryId]['dates'];
    }

    public function titleRows(int $menuId): int
    {
        return \count($this->menus[$menuId]['titles'] ?? []);
    }

    public function labelRows(int $entryId): int
    {
        return \count($this->entries[$entryId]['labels'] ?? []);
    }

    private function reparent(int $entryId, int $parent): void
    {
        $values = $this->entries[$entryId]['values'];
        $this->entries[$entryId]['values'] = new MenuEntryValues($parent, $values->position, $values->targetType, $values->targetId, $values->url, $values->openNewTab, $values->visible);
        $this->entries[$entryId]['dates'][1] = StoredTime::now();
    }

    private function assertFree(string $code, string $menuLocale, ?int $except = null): void
    {
        foreach ($this->menus as $id => $menu) {
            if ($id !== $except && $menu['code'] === $code && $menu['locale'] === $menuLocale) {
                throw new MenuLocaleTakenException(\sprintf('A menu already holds the code "%s" in the language "%s".', $code, $menuLocale));
            }
        }
    }

    private function stored(int $id): StoredMenu
    {
        $menu = $this->menus[$id];

        return new StoredMenu($id, $menu['code'], $menu['locale'], $menu['visible'], $menu['titles'], StoredTime::read($menu['dates'][0]), StoredTime::read($menu['dates'][1]));
    }

    private function storedEntry(int $id): StoredMenuEntry
    {
        $entry = $this->entries[$id];
        $values = $entry['values'];

        return new StoredMenuEntry($id, $entry['menu'], $values->parent, $values->position, $values->targetType, $values->targetId, $values->url, $values->openNewTab, $values->visible, $entry['labels'], StoredTime::read($entry['dates'][0]), StoredTime::read($entry['dates'][1]));
    }
}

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

namespace OpenStudio\CmsBundle\Menu\Admin;

use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Menu\MenuPlacement;
use OpenStudio\CmsBundle\Menu\MenuTargetResolver;
use OpenStudio\CmsBundle\Menu\MenuTargetType;
use OpenStudio\CmsBundle\Menu\MenuTree;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenu;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenuEntry;

/**
 * Reads menus for the back office.
 *
 * Unlike the front-office provider, this one keeps the entries whose target is
 * broken and says what is wrong with them: they are invisible to visitors, so
 * the menu screen is the only place they can be noticed and fixed.
 */
final readonly class CmsMenuRepository
{
    public function __construct(
        private MenuRows $rows,
        private MenuTargetResolver $targets,
        private MenuTree $tree,
        private Languages $languages,
    ) {
    }

    /**
     * The shared menus, each once, with the languages that have a menu of
     * their own under the same code.
     *
     * @return list<array{menu: StoredMenu, entries: int, issues: int, locales: list<string>}>
     */
    public function menus(string $locale): array
    {
        $summaries = [];

        foreach ($this->rows->sharedMenus() as $menu) {
            // What the language being edited reads: its own menu if it has one.
            $entries = $this->rows($this->rows->menuOf($menu->code, $locale) ?? $menu, $locale);

            $summaries[] = [
                'menu' => $menu,
                'entries' => \count($entries),
                'issues' => \count(array_filter($entries, static fn (MenuItemRow $row): bool => !$row->target->isUsable())),
                'locales' => $this->rows->detachedLocales($menu->code),
            ];
        }

        return $summaries;
    }

    /**
     * The shared menus, one per code, by code.
     *
     * @return list<StoredMenu>
     */
    public function sharedMenus(): array
    {
        return $this->rows->sharedMenus();
    }

    public function find(int $id): ?StoredMenu
    {
        return $this->rows->menu($id);
    }

    /**
     * The shared menu of the code.
     */
    public function findByCode(string $code): ?StoredMenu
    {
        return $this->rows->menuOf($code, StoredMenu::SHARED);
    }

    /**
     * The row stored for exactly this locale ('' for the shared menu),
     * without falling back to the shared one.
     */
    public function findForLocale(string $code, string $locale): ?StoredMenu
    {
        return $this->rows->menuOf($code, $locale);
    }

    /**
     * The languages that have a menu of their own under this code.
     *
     * @return list<string>
     */
    public function detachedLocales(string $code): array
    {
        return $this->rows->detachedLocales($code);
    }

    /**
     * The active languages by locale, to name them and show their flag.
     *
     * @return array<string, Language>
     */
    public function languages(): array
    {
        $languages = [];

        foreach ($this->languages->active() as $language) {
            $languages[$language->locale] = $language;
        }

        return $languages;
    }

    /**
     * The menus of a code a menu can be realigned on: every one but itself, the
     * shared menu first ('' as locale).
     *
     * @return list<array{locale: string, entries: int}>
     */
    public function realignSources(string $code, string $targetLocale): array
    {
        $sources = [];

        foreach ([StoredMenu::SHARED, ...$this->rows->detachedLocales($code)] as $locale) {
            $menu = $this->rows->menuOf($code, $locale);

            if ($locale !== $targetLocale && null !== $menu) {
                $sources[] = ['locale' => $locale, 'entries' => $this->entryCount($menu)];
            }
        }

        return $sources;
    }

    public function entryCount(StoredMenu $menu): int
    {
        return $this->rows->entryCount($menu->id);
    }

    /**
     * What realigning a menu on another one would do, for the confirmation:
     * the entries of the target that go, and the entries of the source that
     * take their place.
     *
     * @return array{target: int, source: int}
     *
     * @throws \DomainException when either menu does not exist
     */
    public function realignCounts(string $code, string $targetLocale, string $sourceLocale): array
    {
        $target = $this->rows->menuOf($code, $targetLocale);
        $source = $this->rows->menuOf($code, $sourceLocale);

        if (null === $target || null === $source) {
            throw new \DomainException('There is no such menu to realign.');
        }

        return ['target' => $this->entryCount($target), 'source' => $this->entryCount($source)];
    }

    /**
     * The whole menu, depth-first, ready to be indented.
     *
     * @return list<MenuItemRow>
     */
    public function rows(StoredMenu $menu, string $locale): array
    {
        $items = $this->items($menu->id);
        $placements = $this->placementsOf($items);
        $rows = [];
        $hiddenIds = [];

        foreach ($this->tree->flatten($placements) as $flat) {
            $item = $items[$flat['id']] ?? null;

            if (null === $item) {
                continue;
            }

            $parent = $this->shownParent($placements, $flat['id']);
            $hiddenByParent = isset($hiddenIds[$parent]);
            $hidden = $hiddenByParent || !$item->visible;

            if ($hidden) {
                $hiddenIds[$flat['id']] = true;
            }

            $siblings = $this->tree->children($placements, $parent);
            $offset = array_search($flat['id'], $siblings, true);

            $rows[] = new MenuItemRow(
                item: $item,
                depth: $flat['depth'],
                type: MenuTargetType::fromStorage($item->targetType),
                target: $this->targets->resolve($item, $locale),
                canMoveUp: \is_int($offset) && $offset > 0,
                canMoveDown: \is_int($offset) && $offset < \count($siblings) - 1,
                hidden: $hidden,
                hiddenByParent: $hiddenByParent,
            );
        }

        return $rows;
    }

    public function findItem(StoredMenu $menu, int $itemId): ?StoredMenuEntry
    {
        return $this->rows->entry($menu->id, $itemId);
    }

    /**
     * Entries this one may be filed under: not itself, not its own descendants,
     * and nothing that would push its subtree past the third level.
     *
     * @return array<string, int>
     */
    public function parentChoices(StoredMenu $menu, string $locale, ?int $itemId = null): array
    {
        $items = $this->items($menu->id);
        $placements = $this->placementsOf($items);
        $choices = [];

        foreach ($this->tree->flatten($placements) as $flat) {
            $item = $items[$flat['id']] ?? null;

            if (null === $item) {
                continue;
            }

            $allowed = null === $itemId
                ? $flat['depth'] < MenuTree::MAX_DEPTH
                : $this->tree->canNest($placements, $itemId, $flat['id']);

            if (!$allowed) {
                continue;
            }

            $label = $this->targets->resolve($item, $locale)->label;
            $choices[str_repeat('— ', $flat['depth'] - 1).('' === $label ? '#'.$flat['id'] : $label)] = $flat['id'];
        }

        return $choices;
    }

    /**
     * @return list<MenuPlacement>
     */
    public function placements(int $menuId): array
    {
        return $this->placementsOf($this->items($menuId));
    }

    /**
     * Whether an entry of any menu points at one of these rows, usable or
     * not: an entry hidden because its target is offline shows again once the
     * target is back. Null asks about any row of that kind.
     *
     * @param list<int>|null $ids
     */
    public function linksTo(MenuTargetType $type, ?array $ids = null): bool
    {
        return $this->rows->linksTo($type->value, $ids);
    }

    /**
     * @return array<int, StoredMenuEntry>
     */
    private function items(int $menuId): array
    {
        $items = [];

        foreach ($this->rows->entries($menuId) as $item) {
            $items[$item->id] = $item;
        }

        return $items;
    }

    /**
     * @param array<int, StoredMenuEntry> $items
     *
     * @return list<MenuPlacement>
     */
    private function placementsOf(array $items): array
    {
        return array_values(array_map(
            static fn (StoredMenuEntry $item): MenuPlacement => new MenuPlacement($item->id, $item->parent, $item->position),
            $items
        ));
    }

    /**
     * @param list<MenuPlacement> $placements
     */
    private function shownParent(array $placements, int $id): int
    {
        foreach ($placements as $placement) {
            if ($placement->id !== $id) {
                continue;
            }

            foreach ($placements as $candidate) {
                if ($candidate->id === $placement->parent) {
                    return $placement->parent;
                }
            }

            return MenuTree::ROOT;
        }

        return MenuTree::ROOT;
    }
}

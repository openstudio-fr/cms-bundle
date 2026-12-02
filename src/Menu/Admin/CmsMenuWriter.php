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

use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\MenuPlacement;
use OpenStudio\CmsBundle\Menu\MenuTargetType;
use OpenStudio\CmsBundle\Menu\MenuTree;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuLocaleTakenException;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenu;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenuEntry;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Storage\Transactions;

/**
 * Every write to a menu goes through here, so no caller can forget the two
 * things that must travel with a change: the cached menus have to be dropped,
 * and the change has to end up in the activity log.
 *
 * What is written together is written in one unit of work; the cache, the
 * purge of the pages and the log wait for its end.
 */
final readonly class CmsMenuWriter
{
    public function __construct(
        private Languages $languages,
        private CmsMenuRepository $menus,
        private MenuRows $rows,
        private MenuTree $tree,
        private MenuCache $cache,
        // Menus are drawn on every page, so a change to one makes every
        // cached page stale.
        private CachePurger $httpCache,
        private ActivityLog $activityLog,
        private Transactions $transactions,
    ) {
    }

    /**
     * The code belongs to the shared menu: renaming it renames the menus of
     * the languages detached from it, in the same transaction, so a language
     * never ends up with a menu of its own under a code nobody reads.
     *
     * @param StoredMenu|null $menu the menu to change, null to create a shared one
     *
     * @return int the id of the menu
     *
     * @throws \DomainException when the code is already taken by another menu, or when the code of a detached menu is changed on its own
     */
    public function saveMenu(?StoredMenu $menu, string $locale, string $code, string $title, bool $visible = true): int
    {
        $previousCode = $menu?->code;
        $shared = null === $menu || $menu->isShared();

        if ($previousCode !== $code) {
            if (null !== $previousCode && !$shared) {
                throw new \DomainException('The code of a menu is changed on its shared version, for every language at once.');
            }

            if ($this->rows->codeTaken($code)) {
                throw new \DomainException('Another menu already uses this code.');
            }
        }

        try {
            $id = $this->transactions->run(function () use ($menu, $locale, $code, $title, $visible, $previousCode, $shared): int {
                if (null === $menu) {
                    return $this->rows->addMenu($code, StoredMenu::SHARED, $visible, [$locale => $title]);
                }

                if (null !== $previousCode && $previousCode !== $code && $shared) {
                    $this->rows->renameDetached($previousCode, $code);
                }

                $this->rows->changeMenu($menu->id, $code, $visible, [$locale => $title]);

                return $menu->id;
            });
        } catch (MenuLocaleTakenException $exception) {
            // Backed by the unique index: two administrators saving the same code at once get the message, not an error page.
            throw new \DomainException('Another menu already uses this code.', 0, $exception);
        }

        $this->changed(null === $menu ? 'CREATE' : 'UPDATE', $id, \sprintf('CMS menu "%s" saved', $code));

        return $id;
    }

    /**
     * Deleting the shared menu deletes the menus of the languages detached
     * from it: they share its code, and would otherwise stay behind with no
     * screen listing them.
     */
    public function deleteMenu(StoredMenu $menu): void
    {
        // Entries go with it through the cascade of the storage: they have no meaning
        // outside their menu, and nothing else points at them.
        $this->transactions->run(function () use ($menu): void {
            if ($menu->isShared()) {
                $this->rows->deleteDetached($menu->code);
            }

            $this->rows->deleteMenu($menu->id);
        });

        $this->changed('DELETE', $menu->id, \sprintf('CMS menu "%s" deleted', $menu->code));
    }

    /**
     * Gives a language a menu of its own, starting as a copy of the shared
     * one: its titles, its entries, their labels in every language.
     *
     * @throws \DomainException when the language is not an active one, already has its own menu, or the code has no shared menu
     */
    public function detach(string $code, string $locale): StoredMenu
    {
        if (StoredMenu::SHARED === $locale) {
            throw new \DomainException('Pick the language to give a menu of its own.');
        }

        if (true !== $this->languages->find($locale)?->active) {
            throw new \DomainException('This language is not active on the shop.');
        }

        $shared = $this->rows->menuOf($code, StoredMenu::SHARED) ?? throw new \DomainException('There is no menu with this code.');

        $id = $this->transactions->run(function () use ($shared, $code, $locale): int {
            // Inside the unit, and backed by the unique index: two
            // administrators detaching the same language at once get the
            // message, not an error page.
            if (null !== $this->rows->menuOf($code, $locale)) {
                throw new \DomainException('This language already has a menu of its own.');
            }

            try {
                $id = $this->rows->addMenu($code, $locale, $shared->visible, $shared->titles);
            } catch (MenuLocaleTakenException $exception) {
                throw new \DomainException('This language already has a menu of its own.', 0, $exception);
            }

            $this->copyEntries($shared->id, $id);

            return $id;
        });

        $this->changed('CREATE', $id, \sprintf('CMS menu "%s": %s detached from the shared menu', $code, $locale));

        return $this->rows->menu($id) ?? throw new \LogicException('The menu just detached is not stored.');
    }

    /**
     * Replaces the entries of a menu by a copy of the entries of another menu
     * of the same code: the shared one on a language, a language on another,
     * or a language on the shared one. Replaced, never merged: merging two
     * trees by position gives an order nobody asked for. The titles of the
     * target stay.
     *
     * @throws \DomainException when source and target are the same, or either does not exist
     */
    public function realign(string $code, string $targetLocale, string $sourceLocale): StoredMenu
    {
        if ($targetLocale === $sourceLocale) {
            throw new \DomainException('A menu cannot be realigned on itself.');
        }

        $target = $this->rows->menuOf($code, $targetLocale) ?? throw new \DomainException(StoredMenu::SHARED === $targetLocale ? 'There is no menu with this code.' : 'This language has no menu of its own: detach it first.');
        $source = $this->rows->menuOf($code, $sourceLocale) ?? throw new \DomainException('The menu to copy from does not exist.');

        $this->transactions->run(function () use ($source, $target): void {
            $this->rows->clearEntries($target->id);
            $this->copyEntries($source->id, $target->id);
        });

        $this->changed('UPDATE', $target->id, \sprintf(
            'CMS menu "%s": %s realigned on %s',
            $code,
            '' === $targetLocale ? 'shared menu' : $targetLocale,
            '' === $sourceLocale ? 'shared menu' : $sourceLocale,
        ));

        return $target;
    }

    /**
     * Sends a language back to the shared menu: its own menu and its
     * entries are deleted.
     *
     * @throws \DomainException when the language has no menu of its own
     */
    public function reattach(string $code, string $locale): void
    {
        if (StoredMenu::SHARED === $locale) {
            throw new \DomainException('The shared menu cannot be sent back to itself.');
        }

        $detached = $this->rows->menuOf($code, $locale) ?? throw new \DomainException('This language already reads the shared menu.');

        // The entries go with it.
        $this->transactions->run(fn () => $this->rows->deleteMenu($detached->id));

        $this->changed('DELETE', $detached->id, \sprintf('CMS menu "%s": %s back to the shared menu', $code, $locale));
    }

    /**
     * @param StoredMenuEntry|null $item the entry to change, null to add one
     *
     * @return int the id of the entry
     *
     * @throws \DomainException when the entry cannot sit where it is asked to
     */
    public function saveItem(StoredMenu $menu, ?StoredMenuEntry $item, string $locale, MenuItemData $data): int
    {
        $placements = $this->menus->placements($menu->id);
        $parent = $data->parent;

        if (MenuTree::ROOT !== $parent) {
            $fits = null === $item
                ? $this->tree->depthOf($placements, $parent) < MenuTree::MAX_DEPTH
                : $this->tree->canNest($placements, $item->id, $parent);

            if (!$fits) {
                throw new \DomainException('A menu is three levels deep at most, and an entry cannot be filed under itself.');
            }
        }

        $position = null === $item || $item->parent !== $parent ? $this->nextPosition($placements, $parent) : $item->position;
        $values = new MenuEntryValues(
            $parent,
            $position,
            $data->type->value,
            $data->type->needsTargetId() ? $data->targetId : null,
            MenuTargetType::Url === $data->type ? $data->url : null,
            $data->openNewTab,
            $data->visible,
        );

        $id = $this->transactions->run(function () use ($menu, $item, $locale, $data, $values): int {
            if (null === $item) {
                return $this->rows->addEntry($menu->id, $values, [$locale => $data->label]);
            }

            $this->rows->changeEntry($item->id, $values);
            $this->rows->labelEntry($item->id, $locale, $data->label);

            return $item->id;
        });

        $this->changed(null === $item ? 'CREATE' : 'UPDATE', $menu->id, \sprintf('CMS menu "%s": entry #%d saved', $menu->code, $id));

        return $id;
    }

    /**
     * Removes the entry and everything under it.
     *
     * The cascade is deliberate: menu entries have no bin, and leaving orphans
     * behind would make them reappear at the top level of the menu, visible on
     * the site, in a place nobody put them.
     */
    public function deleteItem(StoredMenu $menu, StoredMenuEntry $item): void
    {
        $placements = $this->menus->placements($menu->id);
        $ids = [$item->id, ...$this->tree->descendants($placements, $item->id)];

        $this->transactions->run(fn () => $this->rows->deleteEntries($menu->id, $ids));

        $this->changed('DELETE', $menu->id, \sprintf('CMS menu "%s": entries removed (%s)', $menu->code, implode(', ', $ids)));
    }

    /**
     * Moves the entry one slot up or down among the entries it shares a parent
     * with.
     */
    public function move(StoredMenu $menu, StoredMenuEntry $item, int $direction): void
    {
        $placements = $this->menus->placements($menu->id);
        $siblings = $this->tree->children($placements, $item->parent);
        $offset = array_search($item->id, $siblings, true);

        if (!\is_int($offset)) {
            return;
        }

        $target = $offset + ($direction < 0 ? -1 : 1);

        if ($target < 0 || $target >= \count($siblings)) {
            return;
        }

        [$siblings[$offset], $siblings[$target]] = [$siblings[$target], $siblings[$offset]];

        $this->transactions->run(fn () => $this->reorder($menu->id, $siblings));

        $this->changed('UPDATE', $menu->id, \sprintf('CMS menu "%s": entry #%d moved', $menu->code, $item->id));
    }

    /**
     * Files the entry under `$parent` at `$position`, what dragging a row in
     * the editor amounts to.
     *
     * @throws \DomainException when the entry cannot sit there
     */
    public function place(StoredMenu $menu, StoredMenuEntry $item, int $parent, int $position): void
    {
        if (!$this->tree->canNest($this->menus->placements($menu->id), $item->id, $parent)) {
            throw new \DomainException('A menu is three levels deep at most, and an entry cannot be filed under itself.');
        }

        $this->transactions->run(function () use ($menu, $item, $parent, $position): void {
            $this->rows->fileUnder($item->id, $parent);

            // Recomputed from the tree *after* the move, so the entry is inserted
            // among its new siblings rather than appended.
            $siblings = $this->tree->children($this->menus->placements($menu->id), $parent);
            $siblings = array_values(array_filter($siblings, static fn (int $sibling): bool => $sibling !== $item->id));
            array_splice($siblings, max(0, min($position - 1, \count($siblings))), 0, [$item->id]);

            $this->reorder($menu->id, $siblings);
        });

        $this->changed('UPDATE', $menu->id, \sprintf('CMS menu "%s": entry #%d moved', $menu->code, $item->id));
    }

    /**
     * @param list<int> $ids
     */
    private function reorder(int $menuId, array $ids): void
    {
        $positions = [];

        foreach ($ids as $index => $id) {
            $positions[$id] = $index + 1;
        }

        $this->rows->setPositions($menuId, $positions);
    }

    /**
     * @param list<MenuPlacement> $placements
     */
    private function nextPosition(array $placements, int $parent): int
    {
        $last = 0;

        foreach ($placements as $placement) {
            if ($placement->parent === $parent) {
                $last = max($last, $placement->position);
            }
        }

        return $last + 1;
    }

    /**
     * Copies every entry of a menu into another, with its labels in every
     * language, then points the copies at each other: `parent` holds the id
     * of an entry, and the copies have new ones.
     */
    private function copyEntries(int $sourceId, int $targetId): void
    {
        $placements = [];
        $newIds = [];

        foreach ($this->rows->entries($sourceId) as $entry) {
            $newIds[$entry->id] = $this->rows->addEntry(
                $targetId,
                new MenuEntryValues(MenuTree::ROOT, $entry->position, $entry->targetType, $entry->targetId, $entry->url, $entry->openNewTab, $entry->visible),
                $entry->labels,
            );
            $placements[] = new MenuPlacement($entry->id, $entry->parent, $entry->position);
        }

        foreach ($this->tree->remappedParents($placements, $newIds) as $id => $parent) {
            if (MenuTree::ROOT !== $parent) {
                $this->rows->fileUnder($id, $parent);
            }
        }
    }

    private function changed(string $action, int $menuId, string $message): void
    {
        $this->transactions->afterCommit(function () use ($action, $menuId, $message): void {
            $this->cache->invalidate();
            $this->httpCache->purge([CacheTags::MENUS]);
            $this->activityLog->record($action, $menuId, $message, CmsResources::MENU);
        });
    }
}

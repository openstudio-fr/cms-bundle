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

namespace OpenStudio\CmsBundle\Menu\Storage;

/**
 * The storage of the menus: the rows of `cms_menu`, `cms_menu_i18n`,
 * `cms_menu_item` and `cms_menu_item_i18n`.
 *
 * A menu is told apart by its code and the language that reads it alone
 * (`menuLocale`), the shared menu having none (StoredMenu::SHARED). A code holds
 * one menu per language, whatever it is: a second one is refused with
 * MenuLocaleTakenException. A code may be taken by a detached menu alone.
 *
 * Texts: a language with no row reads as null, never as another language. Writing
 * a text in a language replaces what was written in it and leaves the others, and
 * no text is stored without its parent. The entries and the texts of a menu go
 * with it, the texts of an entry with the entry.
 *
 * The target of an entry (a type and an id, or an address) is stored as given and
 * never checked, nor the parent. Dates are stamped from the clock of the core
 * (Storage\StoredTime): a write stamps both dates of the row it adds and
 * `updatedAt` of every row it changes. Two leave the dates alone: labelEntry(),
 * a text is not its entry, and setPositions() for an entry whose position stays.
 *
 * What is written together is written through Storage\Transactions: a gesture
 * does not open one of its own.
 */
interface MenuRows
{
    /** The menu of this id, null when there is none. */
    public function menu(int $menuId): ?StoredMenu;

    /** The row stored for exactly this language, '' for the shared menu. Nothing falls back here. */
    public function menuOf(string $code, string $menuLocale): ?StoredMenu;

    /** What a visitor reading this language gets: the menu detached for it when there is one, the shared menu otherwise. */
    public function servedMenu(string $code, string $locale): ?StoredMenu;

    /**
     * The shared menus, by code.
     *
     * @return list<StoredMenu>
     */
    public function sharedMenus(): array;

    /**
     * Every menu, the shared ones and the detached ones: by `menu_locale` ('' first, the shared menus, then the
     * languages in the order the column sorts them), then by id.
     *
     * @return list<StoredMenu>
     */
    public function allMenus(): array;

    /**
     * The languages that have a menu of their own under the code, in the order of the locales.
     *
     * @return list<string>
     */
    public function detachedLocales(string $code): array;

    /** Whether a menu of any language holds the code. */
    public function codeTaken(string $code): bool;

    /**
     * Those of these ids that are the id of a menu row, shared or detached, in ascending order; an id that is no menu
     * is left out and an empty list asks nothing.
     *
     * @param list<int> $menuIds
     *
     * @return list<int>
     */
    public function existingIds(array $menuIds): array;

    /**
     * Adds a menu and gives its id.
     *
     * @param array<string, ?string> $titles by locale
     *
     * @throws MenuLocaleTakenException when the code is already held in that language
     */
    public function addMenu(string $code, string $menuLocale, bool $visible, array $titles = []): int;

    /**
     * Gives the menu this code and visibility, and writes the titles given: the
     * languages not named keep theirs. An unknown menu is left as it is.
     *
     * @param array<string, ?string> $titles by locale
     *
     * @throws MenuLocaleTakenException when the code is already held in the language of the menu
     */
    public function changeMenu(int $menuId, string $code, bool $visible, array $titles): void;

    /**
     * Gives the menus detached from the code, the languages' own, another code.
     *
     * @throws MenuLocaleTakenException when one of the languages already has a menu under the new code
     */
    public function renameDetached(string $from, string $to): void;

    /** Deletes the menu with its titles and its entries. An unknown menu is no error. */
    public function deleteMenu(int $menuId): void;

    /** Deletes the menus detached from the code, the shared menu stays. */
    public function deleteDetached(string $code): void;

    /**
     * The entries of a menu by position, then by id.
     *
     * @return list<StoredMenuEntry>
     */
    public function entries(int $menuId): array;

    /** One entry, null when it is not an entry of that menu. */
    public function entry(int $menuId, int $entryId): ?StoredMenuEntry;

    public function entryCount(int $menuId): int;

    /**
     * Whether an entry of any menu points at one of these targets of that type;
     * null asks about any target of the type.
     *
     * @param list<int>|null $targetIds
     */
    public function linksTo(string $targetType, ?array $targetIds = null): bool;

    /**
     * Adds an entry to a menu and gives its id.
     *
     * @param array<string, ?string> $labels by locale
     */
    public function addEntry(int $menuId, MenuEntryValues $values, array $labels = []): int;

    /** Writes the values of the entry again, its labels kept. An unknown entry is left as it is. */
    public function changeEntry(int $entryId, MenuEntryValues $values): void;

    /** Writes the label of the entry in one language, null leaving it empty. An unknown entry stores no text. */
    public function labelEntry(int $entryId, string $locale, ?string $label): void;

    /** Files the entry under another one (0 for the top level), its position kept. */
    public function fileUnder(int $entryId, int $parent): void;

    /**
     * Gives entries of the menu their positions; one whose position does not
     * change is left as it is, dates included. An entry of another menu is not touched.
     *
     * @param array<int, int> $positions position by entry id
     */
    public function setPositions(int $menuId, array $positions): void;

    /**
     * Deletes these entries of the menu, with their labels. The children of an
     * entry deleted are not touched.
     *
     * @param list<int> $entryIds
     */
    public function deleteEntries(int $menuId, array $entryIds): void;

    /** Deletes every entry of the menu. */
    public function clearEntries(int $menuId): void;

    /**
     * Deletes the entries of every menu that point at the target, each one lifting
     * its children to the place it held.
     *
     * @return int how many entries were deleted
     */
    public function deleteEntriesPointingAt(string $targetType, int $targetId): int;
}

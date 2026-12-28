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

namespace OpenStudio\CmsBundle\ImportExport\Step;

use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Locale\TranslatableText;
use OpenStudio\CmsBundle\Menu\CatalogueMenuTargets;
use OpenStudio\CmsBundle\Menu\MenuTargetType;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenu;

/**
 * The menus of a file, with their entries.
 */
final readonly class MenusStep
{
    public function __construct(
        private Languages $languages,
        private MenuRows $rows,
        private CatalogueMenuTargets $catalogue,
    ) {
    }

    /**
     * @param array<string, int> $pageIds
     */
    public function import(
        SiteDocument $document,
        ImportOptions $options,
        ImportReport $report,
        array $pageIds,
    ): void {
        $menus = $document->menus();
        // The shared menus first, whatever order the file is in: the menu of
        // a language is only taken in beside the shared menu of its code.
        usort($menus, static fn (array $a, array $b): int => (StoredMenu::SHARED === self::menuLocale($b)) <=> (StoredMenu::SHARED === self::menuLocale($a)));

        foreach ($menus as $menu) {
            $code = trim((string) ($menu['code'] ?? ''));

            if ('' === $code) {
                $report->skipped('menus');

                continue;
            }

            $menuLocale = self::menuLocale($menu);

            if (StoredMenu::SHARED !== $menuLocale) {
                if (null === $this->languages->find($menuLocale)) {
                    $report->warn('The menu "%s" of the language %s was left out: this site has no such language.', $code, $menuLocale);
                    $report->skipped('menus');

                    continue;
                }

                // Nothing on this site would list it, and nothing would remove
                // it with the menu of its code.
                if (null === $this->rows->menuOf($code, StoredMenu::SHARED)) {
                    $report->warn('The menu "%s" of the language %s was left out: neither the file nor this site has the shared menu of that code.', $code, $menuLocale);
                    $report->skipped('menus');

                    continue;
                }
            }

            $existing = $this->rows->menuOf($code, $menuLocale);

            if (null !== $existing && !$options->replace) {
                $report->skipped('menus');

                continue;
            }

            // A file written before menus could be hidden has no key: visible.
            $visible = (bool) ($menu['visible'] ?? true);
            $titles = [];

            foreach ($menu['translations'] ?? [] as $locale => $translation) {
                $titles[(string) $locale] = (string) ($translation['title'] ?? $code);
            }

            if (null === $existing) {
                $menuId = $this->rows->addMenu($code, $menuLocale, $visible, $titles);
            } else {
                $menuId = $existing->id;
                $this->rows->changeMenu($menuId, $code, $visible, $titles);
            }

            // The entries of a replaced menu are rebuilt rather than merged:
            // merging two trees by position produces an order nobody asked for.
            $this->rows->clearEntries($menuId);

            $itemIds = [];

            foreach ($menu['items'] ?? [] as $item) {
                $targetType = (string) ($item['target_type'] ?? 'page');
                $targetId = $this->menuTarget($item, $targetType, $pageIds, $report);

                if ('page' === $targetType && null === $targetId) {
                    $report->skipped('menu entries');

                    continue;
                }

                $parentUid = null === ($item['parent'] ?? null) ? null : (string) $item['parent'];

                $labels = [];

                foreach ($item['translations'] ?? [] as $locale => $translation) {
                    $labels[(string) $locale] = $translation['label'] ?? null;
                }

                $itemIds[(string) ($item['uid'] ?? '')] = $this->rows->addEntry($menuId, new MenuEntryValues(
                    parent: null !== $parentUid ? ($itemIds[$parentUid] ?? 0) : 0,
                    position: (int) ($item['position'] ?? 0),
                    targetType: $targetType,
                    targetId: $targetId,
                    url: $item['url'] ?? null,
                    openNewTab: (bool) ($item['open_new_tab'] ?? false),
                    visible: (bool) ($item['visible'] ?? true),
                ), $labels);
            }

            null !== $existing ? $report->replaced('menus') : $report->created('menus');

            if (null !== $existing && StoredMenu::SHARED === $menuLocale) {
                $this->warnAboutKeptMenus($code, $menus, $report);
            }
        }
    }

    /**
     * A shared menu replaced by the file does not reach the languages that
     * have a menu of their own, unless the file carries that language too.
     *
     * @param list<array<mixed>> $menus
     */
    private function warnAboutKeptMenus(string $code, array $menus, ImportReport $report): void
    {
        $inFile = array_map(
            static fn (array $menu): string => self::menuLocale($menu),
            array_filter($menus, static fn (array $menu): bool => trim((string) ($menu['code'] ?? '')) === $code),
        );

        $kept = array_values(array_diff($this->rows->detachedLocales($code), $inFile));

        if ([] !== $kept) {
            $report->warn('The shared menu "%s" was replaced, but the language(s) %s keep a menu of their own that the file does not carry.', $code, implode(', ', $kept));
        }
    }

    /**
     * A file written before languages could have a menu of their own has no
     * key: its menus are the shared ones.
     *
     * @param array<mixed> $menu
     */
    private static function menuLocale(array $menu): string
    {
        $locale = $menu['locale'] ?? null;

        return \is_string($locale) ? trim($locale) : StoredMenu::SHARED;
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, int>   $pageIds
     */
    private function menuTarget(array $item, string $targetType, array $pageIds, ImportReport $report): ?int
    {
        if ('page' !== $targetType) {
            $rawId = $item['target_id'] ?? null;

            // The entry is kept either way: the menu screen lists it with the
            // reason it is not shown, and the item may be created afterwards.
            if (null !== $rawId && !$this->hasTarget($targetType, (int) $rawId)) {
                $report->warn(
                    'A menu entry points at %s of the catalogue by its number (%d), which this site does not have: the entry was kept, and the menu screen lists it as having no target.',
                    self::anItem($targetType),
                    (int) $rawId,
                );
            } elseif (null !== $rawId) {
                $report->warn(
                    'A menu entry points at %s of the catalogue by its number (%d): check that it is the right one on this site.',
                    self::anItem($targetType),
                    (int) $rawId,
                );
            }

            return null !== $rawId ? (int) $rawId : null;
        }

        $uid = $item['target'] ?? null;

        if (null === $uid) {
            return null;
        }

        $pageId = $pageIds[(string) $uid] ?? null;

        if (null === $pageId) {
            $report->warn('A menu entry points at page "%s", which is not in the file: the entry was left out.', (string) $uid);
        }

        return $pageId;
    }

    /**
     * Whether the shop has the item an entry points at; true for what names no item of a shop.
     */
    private function hasTarget(string $targetType, int $id): bool
    {
        $type = MenuTargetType::tryFrom($targetType);

        return match ($type) {
            MenuTargetType::Content, MenuTargetType::Folder, MenuTargetType::Category, MenuTargetType::Product => null !== $this->catalogue->find($type, $id, $this->languages->default()->locale),
            default => true,
        };
    }

    /** One wording per type, so a language can agree it; the type itself for one this version does not know. */
    private static function anItem(string $targetType): TranslatableText
    {
        return match (MenuTargetType::tryFrom($targetType)) {
            MenuTargetType::Product => TranslatableText::of('a product'),
            MenuTargetType::Category => TranslatableText::of('a category'),
            MenuTargetType::Content => TranslatableText::of('a content'),
            MenuTargetType::Folder => TranslatableText::of('a folder'),
            default => TranslatableText::of('a %s', $targetType),
        };
    }
}

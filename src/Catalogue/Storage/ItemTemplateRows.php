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

namespace OpenStudio\CmsBundle\Catalogue\Storage;

/**
 * The page template each catalogue item follows: one per item, the same in every language, kept apart from the
 * documents of the item, which are one row per language. An item with no row follows none. The type is kept by its
 * code, as on a page, and no key ties the two: a type held by an item is refused its deletion (PageTypeWriter).
 */
interface ItemTemplateRows
{
    /** The code of the template of the item, null when it follows none. */
    public function pageTypeOf(string $itemType, int $itemId): ?string;

    /**
     * Every link, by type, then id: the order is guaranteed.
     *
     * @return list<StoredItemTemplate>
     */
    public function all(): array;

    /**
     * How many items follow each template, the ones that no item follows left out.
     *
     * @return array<string, int> by code
     */
    public function countsByPageType(): array;

    /** Gives the item this template, in place of the one it has. `updated_at` moves only when the template changes. */
    public function assign(string $itemType, int $itemId, string $pageType): void;

    /** Forgets the template of the item, with everything kept under it. An item that follows none is no error. */
    public function removeOfItem(string $itemType, int $itemId): void;
}

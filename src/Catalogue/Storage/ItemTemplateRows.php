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

use OpenStudio\CmsBundle\Page\Field\WrittenFields;

/**
 * The page template each catalogue item follows: one per item, the same in every language, kept apart from the
 * documents of the item, which are one row per language. An item with no row follows none. The type is kept by its
 * code, as on a page, and no key ties the two: a type held by an item is refused its deletion (PageTypeWriter).
 *
 * The values of the fields of the template are kept with the link, as strings the storage does not read: another template
 * leaves them where they are. No write of the values moves the dates of the link.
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

    /** The values of the item seen from this language, all null when it holds none; null when it follows no template. */
    public function fieldsOf(string $itemType, int $itemId, string $locale): ?StoredItemFields;

    /**
     * The languages the item holds values of its own in, in alphabetical order.
     *
     * @return list<string>
     */
    public function fieldLocales(string $itemType, int $itemId): array;

    /**
     * Writes the values of the draft, the shared ones and the ones of this language; what is online stays.
     *
     * @throws \LogicException when the item follows no template
     */
    public function saveDraftFields(string $itemType, int $itemId, string $locale, WrittenFields $fields): void;

    /** Puts online the values of the draft, the shared ones and the ones of this language. An item that follows no template is no error. */
    public function publishFields(string $itemType, int $itemId, string $locale): void;

    /**
     * Writes every value at once, as an import brings them.
     *
     * @throws \LogicException when the item follows no template
     */
    public function overwriteFields(string $itemType, int $itemId, string $locale, StoredItemFields $fields): void;

    /** Forgets the template of the item, with everything kept under it. An item that follows none is no error. */
    public function removeOfItem(string $itemType, int $itemId): void;
}

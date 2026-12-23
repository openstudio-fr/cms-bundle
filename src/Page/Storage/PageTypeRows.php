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

namespace OpenStudio\CmsBundle\Page\Storage;

/**
 * The storage of the page types: the rows of `cms_page_type` and `cms_page_type_i18n`.
 *
 * A code is compared as the column compares it, which ignores case and accents: `DEFAULT` finds `default`. Whether a
 * string is a code at all (PageTypeCode) is the business of the caller, never checked here. The code is unique: a
 * second type with a code the column takes for a held one is never stored.
 *
 * Texts: a language with no row reads as null, never as another language. Writing a language replaces what was
 * written in it and leaves the others. The texts go with their type. Dates are stamped from the clock of the core
 * (Storage\StoredTime): a write stamps both dates of the row it adds and `updatedAt` of the row it changes.
 *
 * What is written together is written through Storage\Transactions: a gesture does not open one of its own.
 */
interface PageTypeRows
{
    /**
     * Every code stored, in the order the column sorts them.
     *
     * @return list<string>
     */
    public function codes(): array;

    public function has(string $code): bool;

    public function type(string $code): ?StoredPageType;

    /**
     * Every type, in the order of codes().
     *
     * @return list<StoredPageType>
     */
    public function types(): array;

    /** The fields of the type alone, as stored; null for a type without any, or without a row. */
    public function fieldsOf(string $code): ?string;

    /** Adds the type and gives its id; null, nothing stored, when the code is held already. */
    public function add(string $code): ?int;

    /**
     * Writes the values of the type and its texts in one language, the type created when the code is not held. The
     * other languages keep their texts. Gives the id of the type.
     */
    public function describe(string $code, string $locale, ?string $title, ?string $description, PageTypeDescription $values): int;

    /** Writes the fields of the type (null: it has none), the type created when the code is not held. Gives the id of the type. */
    public function writeFields(string $code, ?string $fields): int;

    /**
     * Writes what the type applies to (null: pages only), the type created when the code is not held. Gives the id of the
     * type.
     */
    public function writeAppliesTo(string $code, ?string $appliesTo): int;

    /** Deletes the type with its texts. A code not held is no error. */
    public function delete(string $code): void;
}

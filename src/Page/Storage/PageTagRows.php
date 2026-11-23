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

use OpenStudio\CmsBundle\Page\PageTagExistsException;

/**
 * The storage of the tags of the pages: the rows of `cms_tag`.
 *
 * A name is compared as the column compares it, which ignores case and accents, whatever characters it holds
 * (`100%` and `a*` are names, never patterns). The name is unique: another tag whose name the column takes for the
 * same is refused with PageTagExistsException. Names are stored as given; normalizing them is the caller's.
 *
 * The pages that carry a tag are not read here. Deleting a tag detaches them by the key of the page table (ON DELETE
 * SET NULL). Dates are stamped from the clock of the core (Storage\StoredTime).
 */
interface PageTagRows
{
    /**
     * Every tag, in the order the column sorts the names.
     *
     * @return list<StoredTag>
     */
    public function all(): array;

    public function find(int $id): ?StoredTag;

    public function findByName(string $name): ?StoredTag;

    /**
     * @throws PageTagExistsException when a tag has this name already
     */
    public function add(string $name, ?string $color, ?string $textColor): StoredTag;

    /**
     * An unknown tag is left as it is.
     *
     * @throws PageTagExistsException when another tag has this name already
     */
    public function rename(int $id, string $name): void;

    /** Writes both colors, null leaving one empty. An unknown tag is left as it is. */
    public function recolor(int $id, ?string $color, ?string $textColor): void;

    /** Deletes the tag. An unknown tag is no error. */
    public function delete(int $id): void;
}

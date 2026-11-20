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

namespace OpenStudio\CmsBundle\Settings;

/**
 * What the product asks of its host about its own settings: a string saved
 * under a name, scoped to the product, one value for every language.
 *
 * The store keeps strings and nothing else: flags are `'1'` or `'0'`,
 * numbers are decimal strings, lists are JSON or text. The classes that read a
 * setting cast it, give its default and bound it; the store only says whether
 * a value was saved, and which.
 */
interface SettingStore
{
    /**
     * The value saved under this name: null when none was ever saved, and an
     * empty string when an empty one was, which a reader may tell apart.
     */
    public function get(string $name): ?string;

    /** Visible to the next read at once, in the same request. */
    public function set(string $name, string $value): void;

    /** Back to never saved; a name never saved stays so. */
    public function delete(string $name): void;
}

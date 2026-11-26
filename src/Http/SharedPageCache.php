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

namespace OpenStudio\CmsBundle\Http;

/**
 * A shared cache the host runs itself, which decides whether a page may be
 * kept and writes its headers: the module only names what the page shows.
 *
 * A host with none gives none (`PageCacheListener` then writes the headers
 * itself, by `PageCachePolicy`).
 */
interface SharedPageCache
{
    /** Whether the host has turned its shared cache on. */
    public function isActive(): bool;

    /**
     * Files the page being answered under these tags, so that a purge of one
     * of them reaches it.
     *
     * @param list<string> $tags
     */
    public function tag(array $tags): void;
}

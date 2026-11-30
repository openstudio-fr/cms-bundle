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

namespace OpenStudio\CmsBundle\Settings\Admin;

use OpenStudio\CmsBundle\Settings\SiteMode;

/**
 * What a host that has a shop does with the site mode of the settings screen (showcase or shop), which a host without
 * a shop does not have: whether the screen offers the choice at all, what follows a saved mode, and whether the
 * profile of the people who write a showcase site exists.
 */
interface SiteModeHost
{
    /** Whether the screen offers the choice; a host that does not never saves the mode either. */
    public function offersSiteMode(): bool;

    /** Whether the profile an editor of a showcase site works under exists on this host. */
    public function editorProfileExists(): bool;

    /**
     * Called once the mode is saved: the host makes what depends on it follow.
     *
     * @return string|null a notice for the administrator, untranslated (the module's domain), or null
     */
    public function followed(SiteMode $mode): ?string;
}

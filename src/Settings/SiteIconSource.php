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
 * Where a host keeps the icon of the site: the name of the file an administrator chose and the one folder
 * it lives in. What may be served is decided by SiteIcon, not here.
 */
interface SiteIconSource
{
    /**
     * The name the host stored, as it stored it (the rules of a name are SiteIcon's), null when none is set.
     */
    public function fileName(): ?string;

    /**
     * The folder the file is in, without a trailing separator; '' when the host has no icon folder.
     */
    public function directory(): string;
}

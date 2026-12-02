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

namespace OpenStudio\CmsBundle\Component\Admin;

/**
 * Where a host shows every component of the theme drawn, when it has a toolkit to show them in: the screens of the
 * components and of the content link to it. Null where the host has none (the link is then not drawn).
 */
interface ToolkitAddresses
{
    /** The page that draws every component offered to pages, null where the toolkit does not answer. */
    public function url(): ?string;

    /** The section of one component on that page, null where the toolkit does not answer. */
    public function component(string $name): ?string;
}

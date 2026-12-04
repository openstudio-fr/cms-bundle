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

namespace OpenStudio\CmsBundle\Http\Admin;

/**
 * One link of the CMS section of the navigation of the back office, for an administrator who may open it.
 */
final readonly class NavigationEntry
{
    public function __construct(
        /** What the host places the entry by: `pages`, `tags`, `header-zone`… */
        public string $key,
        public string $label,
        public string $url,
        /** The name of the Symfony route of the entry. */
        public string $route,
        /** The `data-testid` of the link, null when it has none. */
        public ?string $testId,
        /** Whether the screen on display is this entry or one under it. */
        public bool $active,
    ) {
    }
}

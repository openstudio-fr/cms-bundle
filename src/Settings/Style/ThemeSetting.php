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

namespace OpenStudio\CmsBundle\Settings\Style;

/**
 * One thing the theme lets a site change: a CSS variable, and what the theme gives it.
 */
final readonly class ThemeSetting
{
    /**
     * @param string $written what the theme writes, which may point at another variable (`var(--color-dark)`)
     * @param string $value   what it comes to: a colour in six digits, a length, a weight, a list of fonts
     */
    public function __construct(
        public string $variable,
        public StyleKind $kind,
        public string $written,
        public string $value,
    ) {
    }
}

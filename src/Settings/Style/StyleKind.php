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

use OpenStudio\CmsBundle\Settings\FontStacks;

/**
 * What a style setting holds, told from the name of the CSS variable, and what a choice for it may look like.
 *
 * A choice ends up in a stylesheet served to the visitors: what has not the shape of its kind is refused here, never
 * quoted or escaped later.
 */
enum StyleKind: string
{
    case Color = 'color';
    case Font = 'font';
    case Size = 'size';
    case LineHeight = 'line-height';
    case Weight = 'weight';

    private const string NUMBER = '(?:\d{1,4}(?:\.\d{1,4})?)';

    /** The kind of a variable of the theme, or null when the screen does not offer it. */
    public static function of(string $variable): ?self
    {
        return match (true) {
            1 !== preg_match('/^--[a-z][a-z0-9-]{0,80}$/D', $variable) => null,
            str_starts_with($variable, '--color-') => self::Color,
            // Without the sizes of the buttons: those of Flexy do not read theirs, and a setting that changes nothing is
            // not offered.
            1 === preg_match('/^--font-size-(?:h[1-6]-[dm]|paragraph-\d|indication(?:-small)?)$/D', $variable) => self::Size,
            1 === preg_match('/^--line-height-(?:h[1-6]-[dm]|paragraph-\d)$/D', $variable) => self::LineHeight,
            1 === preg_match('/^--font-weight-(?:h[1-6]|indication)$/D', $variable) => self::Weight,
            1 === preg_match('/^--font-(?!size-|weight-|family-)/', $variable) => self::Font,
            default => null,
        };
    }

    public function accepts(string $choice, FontStacks $stacks): bool
    {
        return match ($this) {
            self::Color => 1 === preg_match('/^#[0-9a-f]{6}$/D', $choice),
            self::Size => 1 === preg_match('/^'.self::NUMBER.'(?:rem|px)$/D', $choice) && (float) $choice > 0,
            self::LineHeight => 1 === preg_match('/^'.self::NUMBER.'(?:rem|px)?$/D', $choice) && (float) $choice > 0,
            self::Weight => 1 === preg_match('/^[1-9]00$/D', $choice),
            self::Font => self::isFont($choice, $stacks),
        };
    }

    /**
     * A stack of installed fonts (`stack:garamond`), an uploaded file (`file:Recoleta.woff2`) or another font of the
     * theme, by its variable (`theme:--font-roboto`).
     */
    private static function isFont(string $choice, FontStacks $stacks): bool
    {
        [$source, $name] = [...explode(':', $choice, 2), ''];

        return match ($source) {
            'stack' => $stacks->has($name),
            'file' => 1 === preg_match('/^[a-zA-Z0-9-]+\.woff2$/D', $name),
            'theme' => self::Font === self::of($name),
            default => false,
        };
    }
}

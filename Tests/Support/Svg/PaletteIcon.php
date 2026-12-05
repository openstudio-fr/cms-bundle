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

namespace OpenStudio\CmsBundle\Tests\Support\Svg;

/**
 * The icon the tests of the colours of an SVG read, in the bundle and in the module.
 */
final class PaletteIcon
{
    /** Four dark shapes, a green circle and a white check: the icon of the plan. */
    public const string ICON = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24">'
        .'<path d="M2 2h10v10H2z" fill="#1C1C1C"/><path d="M4 14h6v6H4z" fill="#1c1c1c"/>'
        .'<path d="M14 4h6v4h-6z" fill="#1C1C1C"/><path d="M2 21h8v1H2z" fill="rgb(28,28,28)"/>'
        .'<circle cx="17" cy="17" r="5" fill="#22A06B"/>'
        .'<path d="M15 17l1.5 1.5L19 16" fill="none" stroke="#fff" stroke-width="1.5"/></svg>';
}

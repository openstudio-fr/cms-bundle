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

namespace OpenStudio\CmsBundle\Showcase;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `cms_component_preview('cms:richtext')`: the address of the signed preview of a component of the catalogue, for the
 * frame of the showcase. Signed when the page is drawn, so that it is valid for the hour that follows.
 */
final class ShowcaseTwigExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('cms_component_preview', [ShowcaseFrameRuntime::class, 'address']),
        ];
    }
}

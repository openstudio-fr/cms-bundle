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

use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Preview\ComponentPreviewLink;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * The answer behind `cms_component_preview()`: the preview of a component, in the default language of the site.
 */
final readonly class ShowcaseFrameRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private ComponentPreviewLink $links,
        private Languages $languages,
    ) {
    }

    public function address(string $name): string
    {
        return $this->links->section($name, $this->languages->default()->locale);
    }
}

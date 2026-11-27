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

use OpenStudio\CmsBundle\Content\Site\SiteComponentStyles;
use OpenStudio\CmsBundle\Front\BlockStyles;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The addresses of the stylesheets of the CMS, in the order a page links them: the socle of the block catalogue,
 * the components the site made, then the choices of the site (never while nothing is configured).
 *
 * The one place that decides it: the places write them as links, the read API lists them.
 */
final readonly class SiteStylesheets
{
    public function __construct(
        private SiteStyles $styles,
        private BlockStyles $blocks,
        private UrlGeneratorInterface $urls,
        private ?SiteComponentStyles $components = null,
    ) {
    }

    /**
     * @return list<string>
     */
    public function hrefs(): array
    {
        $links = [
            $this->urls->generate('cms.block_styles', ['v' => $this->blocks->version()]),
        ];

        // The components the site made come after the blocks, before the
        // choices of the site, and only when one of them has styles.
        $componentStyles = $this->components?->css() ?? '';

        if ('' !== $componentStyles) {
            $links[] = $this->urls->generate('cms.site_component_styles', ['v' => SiteComponentStyles::versionOf($componentStyles)]);
        }

        if (!$this->styles->typography()->isEmpty()) {
            $links[] = $this->urls->generate('cms.site_styles', ['v' => $this->styles->version()]);
        }

        return $links;
    }
}

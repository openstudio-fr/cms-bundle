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

namespace OpenStudio\CmsBundle\Page;

use OpenStudio\CmsBundle\Theme\FrontTheme;

/**
 * Picks the template a page of a given type is rendered with:
 *
 *   1. `cmspage-{type}` as the theme finds it — the theme, the themes it
 *      inherits from, and the front templates other modules contribute;
 *   2. `cmspage-{type}` shipped in `templates/front/` of this module;
 *   3. `cmspage` of the theme;
 *   4. `cmspage` of this module.
 *
 * The front renderer and the page types screen both ask this class, so what
 * the back office announces is what a visitor gets.
 *
 * Only asks the theme whether a file exists, never configures its engine: on
 * Thelia, configuring the shared Twig parser on the front theme adds the theme
 * directories to the loader of the back-office screens, which is where the
 * types screen runs.
 */
final readonly class PageTemplateResolver
{
    public const string BASE_TEMPLATE = 'cmspage';

    private const string MODULE_NAMESPACE = '@TheliaCMSModule/front/';

    public function __construct(
        private FrontTheme $theme,
        private ?string $moduleFrontDirectory = null,
    ) {
    }

    /** The folder of the page templates the module ships: `templates/front` at its root. */
    public static function defaultFrontDirectory(): string
    {
        return \dirname(__DIR__, 2).'/templates/front';
    }

    public function resolve(string $pageType): PageTemplate
    {
        $typed = self::BASE_TEMPLATE.'-'.PageTypeCode::orDefault($pageType);
        $file = $this->theme->templateFile($typed);

        if (null !== $file) {
            return new PageTemplate($file, PageTemplateSource::Theme);
        }

        if (is_file(($this->moduleFrontDirectory ?? self::defaultFrontDirectory()).'/'.$typed.'.html.twig')) {
            return new PageTemplate(self::MODULE_NAMESPACE.$typed.'.html.twig', PageTemplateSource::Module);
        }

        $file = $this->theme->templateFile(self::BASE_TEMPLATE);

        if (null !== $file) {
            return new PageTemplate($file, PageTemplateSource::ThemeFallback);
        }

        return new PageTemplate(self::MODULE_NAMESPACE.self::BASE_TEMPLATE.'.html.twig', PageTemplateSource::ModuleFallback);
    }
}

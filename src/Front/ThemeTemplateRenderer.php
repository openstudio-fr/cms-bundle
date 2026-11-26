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

namespace OpenStudio\CmsBundle\Front;

use OpenStudio\CmsBundle\Theme\FrontTheme;

/**
 * Renders a front-office template the theme may override.
 *
 * Asking the host's engine for a template the theme does not ship can fail the
 * request (on Thelia, no parser is found and it dies with a 500). Asking the
 * theme first which file it ships, then drawing the one it names or the
 * fallback, is what lets a theme take over the layout of a page or of a block
 * while the module still works on a theme that knows nothing about it.
 */
final readonly class ThemeTemplateRenderer
{
    public function __construct(
        private FrontTheme $theme,
    ) {
    }

    /**
     * @param string               $themeTemplate    path relative to the theme root, without extension
     * @param string               $fallbackTemplate namespaced path used when the theme ships none
     * @param array<string, mixed> $context
     */
    public function render(string $themeTemplate, string $fallbackTemplate, array $context = []): string
    {
        return $this->theme->render($this->theme->templateFile($themeTemplate) ?? $fallbackTemplate, $context);
    }

    /**
     * Renders a template already chosen, a file name the theme finds or a
     * namespaced path, with the engine configured on the active theme.
     *
     * @param array<string, mixed> $context
     */
    public function renderTemplate(string $template, array $context = []): string
    {
        return $this->theme->render($template, $context);
    }
}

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

namespace OpenStudio\CmsBundle\Theme;

/**
 * What the product asks of the front theme of its host: where its files are,
 * which template it ships, how to draw one, and how its components are named.
 * A host has one active theme, which may inherit from others.
 */
interface FrontTheme
{
    /**
     * The folders of the theme, the theme itself first and then the themes it
     * inherits from, nearest first: a file found in an earlier folder hides
     * the same file of a later one. Empty when the host has no theme; an
     * adapter raises when the theme it is set to is not installed (Thelia).
     *
     * @return list<string> absolute paths, without a trailing separator
     */
    public function directories(): array;

    /**
     * The file that draws a template of the theme, or null when the theme and
     * the themes it inherits from ship none. The name is relative to the root
     * of the theme and has no extension (`cmspage-recipe`, `sections/hero`);
     * what comes back is the name to hand to render() (`cmspage-recipe.html.twig`).
     *
     * Asking never configures the host's template engine, so a screen of the
     * back office may ask.
     */
    public function templateFile(string $name): ?string;

    /**
     * Draws a template already chosen with the engine of the theme: a file
     * templateFile() gave, or a namespaced path of the host
     * (`@TheliaCMSModule/front/cmspage.html.twig`).
     *
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context = []): string;

    /**
     * The namespace under which the components of the theme are read: the
     * component `Layouts:Band:Base` is the template `@<namespace>/Layouts/Band/Base.html.twig`.
     * The name has no leading `@`.
     */
    public function componentNamespace(): string;

    /**
     * Whether the theme draws its six headings with a look of its own (a
     * class per level, `h1` to `h6`, that works whatever the element), which
     * a page may ask for by its name. A theme that declares looks of its own
     * overrides this answer.
     */
    public function shipsHeadingLooks(): bool;

    /**
     * Whether the host serves this view of the theme at an address of its
     * own name (`/contact` for the view `contact`): the theme ships the
     * template and does not declare it internal (a layout, a step of the
     * checkout). The checker of a generated document reads it to tell a link
     * to such an address from a broken one. A host with no route that serves
     * a view by its name answers false.
     */
    public function servesView(string $view): bool;
}

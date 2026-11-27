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

namespace OpenStudio\CmsBundle\Locale;

use Symfony\Component\HttpFoundation\Request;

/**
 * What the product asks of its host about languages: which ones the site
 * offers, which one is the default, which one a visitor reads, and which one
 * an administrator is editing.
 */
interface Languages
{
    /**
     * The languages the site offers, in the order the host sets: the order of
     * alternates, of the sitemap and of the language tabs of a screen.
     *
     * @return list<Language>
     */
    public function active(): array;

    /** The language of the site when nothing else says which one. */
    public function default(): Language;

    /**
     * The language of this locale, offered or switched off: a locale sent by a
     * browser or found in an import is checked here, never trusted. Null when
     * the host has no such language.
     */
    public function find(string $locale): ?Language;

    /**
     * The language the visitor of the current request reads; the default one
     * outside a request (a command, a message handler) or when the request
     * says none.
     */
    public function visitor(): Language;

    /**
     * Whether the root of the site (`/`, on the base of this language) answers in it for the current request.
     *
     * The home page of a language the root does not serve has no root to leave for: it is served on its own address,
     * and every address that points at it (hreflang, the switcher, the canonical) gives that address.
     */
    public function rootServes(string $locale): bool;

    /**
     * The language an administrator is editing on a screen: the one the
     * request asks for when the site offers it, kept in the session for the
     * screens that follow; else the one kept; else the first one offered. It
     * is independent from the language the screens are shown in.
     */
    public function edited(Request $request): Language;
}

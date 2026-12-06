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

use Symfony\Component\HttpFoundation\Request;

/**
 * The addresses the edit button of the site opens, which each host writes its own way: the way an
 * edited language is named in the address of a screen, and which catalogue item a page is about.
 *
 * Thelia names the language by its id (`edit_language_id`) and has a catalogue; a Symfony host names it
 * by its locale (`edit_locale`) and has none.
 */
interface EditButtonLinks
{
    /**
     * The content screen of a CMS page, opened on the language given.
     */
    public function ofPage(int $pageId, string $locale): string;

    /**
     * The content screen of the catalogue item the page of the request is about, when the page printed
     * its document; null when the page is about no item, or when the host has no catalogue.
     */
    public function ofCatalogueItem(Request $request, string $locale): ?string;
}

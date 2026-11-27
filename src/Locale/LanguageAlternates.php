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

/**
 * What a language switcher shows: the page being served in each language it can be read in.
 *
 * `cms_page_alternates()` answers it in a template, whichever host draws the template.
 */
interface LanguageAlternates
{
    /**
     * Every active language the current page exists in, the current one included and flagged, in
     * the order of the site; a language the page cannot be reached in is left out.
     *
     * @return list<array{locale: string, code: string, title: string, url: string, current: bool}>
     */
    public function all(): array;
}

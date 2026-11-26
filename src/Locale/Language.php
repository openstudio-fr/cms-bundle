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
 * A language of the site, as the product reads it of its host.
 *
 * The locale (`fr_FR`) is what the product stores, in its translated rows and
 * in the source of a translation; the code (`fr`) is what a page prints in its
 * `lang` and `hreflang`; the title is what a screen or a switcher shows.
 */
final readonly class Language
{
    /**
     * @param string|null $domain  the address the site is served on in this language (`https://en.example.com`)
     *                             when the host gives it a domain of its own; null when it serves every
     *                             language on one address
     * @param bool        $active  whether the site offers this language; one switched off is still found,
     *                             never listed
     * @param bool        $visible whether the site shows this language to its visitors; a language offered
     *                             and not shown is still edited and still found, but a crawler is not told of it
     */
    public function __construct(
        public string $locale,
        public string $code,
        public string $title,
        public ?string $domain = null,
        public bool $active = true,
        public bool $visible = true,
    ) {
    }
}

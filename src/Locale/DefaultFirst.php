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
 * The languages of the site with the default one first, then the others in
 * the order of the site: what an import reads the texts of an item in, so
 * that the default language names what it has in no other.
 */
final class DefaultFirst
{
    /**
     * @return list<Language>
     */
    public static function of(Languages $languages): array
    {
        $default = $languages->default();
        $ordered = [$default];

        foreach ($languages->active() as $language) {
            if ($language->locale !== $default->locale) {
                $ordered[] = $language;
            }
        }

        return $ordered;
    }
}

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

namespace OpenStudio\CmsBundle\Tests\Support;

/**
 * What `utf8mb4_general_ci` makes equal, for the doubles that hold a unique code or name: the case and the accents
 * do not tell two strings apart.
 */
final class GeneralCollation
{
    public static function fold(string $text): string
    {
        $decomposed = \Normalizer::normalize($text, \Normalizer::FORM_D);

        return mb_strtolower((string) preg_replace('/\p{Mn}/u', '', \is_string($decomposed) ? $decomposed : $text));
    }

    /** Orders two strings as the column sorts them. */
    public static function compare(string $a, string $b): int
    {
        return strcmp(self::fold($a), self::fold($b)) ?: strcmp($a, $b);
    }
}

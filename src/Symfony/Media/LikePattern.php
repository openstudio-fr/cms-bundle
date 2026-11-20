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

namespace OpenStudio\CmsBundle\Symfony\Media;

/**
 * A text to find, made a pattern for `LIKE`: the wildcards it holds (`%`, `_`)
 * and the escape character (`\`) stand for themselves. The comparison is made
 * on lower-cased values, never by the collation of the database.
 */
final class LikePattern
{
    /** The text, lower-cased and escaped, between two `%`: a value that holds it. */
    public static function containing(string $text): string
    {
        return '%'.addcslashes(mb_strtolower($text, 'UTF-8'), '\\%_').'%';
    }
}

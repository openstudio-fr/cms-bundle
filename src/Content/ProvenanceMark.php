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

namespace OpenStudio\CmsBundle\Content;

/**
 * The mark of a generated content (AI Act, article 50(2)) as the module
 * stores it: the JSON of `Provenance::toArray()` (the mark of the AI port),
 * NULL for a content a person wrote. The core writes and reads the shape; the
 * module only keeps it next to the content and copies it with the content.
 *
 * It is a column and not an attribute of the HTML: the sanitizer of the
 * published HTML removes every `data-*` it does not know, and the template
 * prints the mark when the page is served.
 *
 * Reading a stored mark back (an import) is the core's: ProvenanceNormalizer.
 */
final class ProvenanceMark
{
    /**
     * @param array<string, mixed>|null $stored what `Provenance::toArray()` gives, written as it is
     */
    public static function encode(?array $stored): ?string
    {
        return null === $stored ? null : json_encode($stored, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}

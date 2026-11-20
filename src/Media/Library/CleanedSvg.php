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

namespace OpenStudio\CmsBundle\Media\Library;

/**
 * A drawing the media library accepts: the document to store, what the
 * cleaning changed in it, and its size in pixels.
 *
 * A document that needed no change keeps its exact bytes. One whose layout an
 * HTML page would read differently (a CDATA section) is rewritten with no
 * change listed: compare the content, not the list, to know if it differs.
 */
final readonly class CleanedSvg
{
    /**
     * @param list<SvgChange> $changes the comments first, then the namespace added, the others in the order of the document, the `viewBox` added last
     */
    public function __construct(
        public string $content,
        public array $changes,
        public float $width,
        public float $height,
    ) {
    }
}

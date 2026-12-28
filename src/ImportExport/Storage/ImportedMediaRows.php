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

namespace OpenStudio\CmsBundle\ImportExport\Storage;

/**
 * Which image of the library a file received by an import became. The library may change a file it stores (an SVG is
 * cleaned, a video converted), so its content alone would not say that the same file came already.
 */
interface ImportedMediaRows
{
    /** The image the file of this content became, whether the library still holds it or not; null for none. */
    public function imageOf(string $sha256): ?int;

    /** Writes down the image, in the place of the one the same content had become. */
    public function remember(string $sha256, int $imageId): void;
}

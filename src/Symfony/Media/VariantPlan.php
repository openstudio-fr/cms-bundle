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
 * A variant in pixels, in the order it is made: the region cut out of the
 * source, the size it is brought to, the canvas of the margins if any, the
 * mirror, the turn, the grey.
 */
final readonly class VariantPlan
{
    public function __construct(
        public int $regionLeft,
        public int $regionTop,
        public int $regionWidth,
        public int $regionHeight,
        public int $width,
        public int $height,
        public ?int $canvasWidth,
        public ?int $canvasHeight,
        public bool $mirror,
        public float $angle,
        public bool $grayscale,
        public string $format,
    ) {
    }
}

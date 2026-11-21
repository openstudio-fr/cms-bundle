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
 * What the address of a variant says, read and checked as text: the region and
 * the size are still to be measured against the source (`VariantRequestReader::plan()`).
 */
final readonly class VariantRequest
{
    /**
     * @param array{kind: string, numbers: list<float|int>}                $regionParts `full`, `square`, `pixels` or `percentages`
     * @param array{kind: string, numbers: list<float|int>, enlarge: bool} $sizeParts   `max`, `percentage`, `exact`, `width`, `height`, `fit` or `margins`
     */
    public function __construct(
        public string $region,
        public string $size,
        public string $rotation,
        public string $quality,
        public string $format,
        public array $regionParts,
        public array $sizeParts,
        public bool $mirror,
        public float $angle,
        public bool $grayscale,
    ) {
    }

    /** The place of the variant below the folder of its image, the words of the address as written. */
    public function relativePath(): string
    {
        return \sprintf('%s/%s/%s/%s.%s', $this->region, $this->size, $this->rotation, $this->quality, $this->format);
    }
}

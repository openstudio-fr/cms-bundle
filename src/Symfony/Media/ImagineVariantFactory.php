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

use Imagine\Image\ImagineInterface;
use Liip\ImagineBundle\Imagine\Filter\FilterManager;
use Liip\ImagineBundle\Model\FileBinary;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Makes a variant of a picture with the filters of liip/imagine-bundle, built
 * from the request: no filter set of the application is involved.
 */
final readonly class ImagineVariantFactory
{
    private const int QUALITY = 90;

    public function __construct(
        private FilterManager $filters,
        #[Autowire(service: 'liip_imagine')]
        private ImagineInterface $imagine,
    ) {
    }

    /** Whether the driver of the application writes this format: JPEG 2000 only with Imagick built for it. */
    public function canWrite(string $format): bool
    {
        if ('jp2' !== $format) {
            return true;
        }

        return $this->imagine instanceof \Imagine\Imagick\Imagine && class_exists(\Imagick::class) && [] !== \Imagick::queryFormats('JP2');
    }

    /**
     * @param string $path     the file of the picture
     * @param string $mimeType the type the picture is stored as
     *
     * @return string the bytes of the variant
     */
    public function make(string $path, string $mimeType, VariantPlan $plan): string
    {
        $binary = new FileBinary($path, $mimeType, pathinfo($path, \PATHINFO_EXTENSION));
        $format = 'jpg' === $plan->format ? 'jpeg' : $plan->format;

        return $this->filters->apply($binary, [
            'filters' => $this->filtersOf($plan),
            'format' => $format,
            'quality' => self::QUALITY,
        ])->getContent();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function filtersOf(VariantPlan $plan): array
    {
        $filters = [];

        $filters['crop'] = ['start' => [$plan->regionLeft, $plan->regionTop], 'size' => [$plan->regionWidth, $plan->regionHeight]];
        $filters['resize'] = ['size' => [$plan->width, $plan->height]];

        if (null !== $plan->canvasWidth && null !== $plan->canvasHeight) {
            $filters['background'] = ['size' => [$plan->canvasWidth, $plan->canvasHeight], 'color' => '#fff', 'position' => 'center'];
        }

        if ($plan->mirror) {
            $filters['flip'] = ['axis' => 'x'];
        }

        if (0.0 !== $plan->angle) {
            $filters['rotate'] = ['angle' => $plan->angle];

            if (0.0 !== fmod($plan->angle, 90.0)) {
                // The driver rounds the box of a turned picture as it likes: the box is the whole pixels that hold it.
                $radians = deg2rad($plan->angle);
                $width = $plan->canvasWidth ?? $plan->width;
                $height = $plan->canvasHeight ?? $plan->height;
                $filters['fixed'] = [
                    'width' => (int) ceil(round($width * abs(cos($radians)) + $height * abs(sin($radians)), 6)),
                    'height' => (int) ceil(round($width * abs(sin($radians)) + $height * abs(cos($radians)), 6)),
                ];
            }
        }

        if ($plan->grayscale) {
            $filters['grayscale'] = [];
        }

        return $filters;
    }
}

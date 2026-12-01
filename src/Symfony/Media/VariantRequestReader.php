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
 * Reads the region, the size, the rotation, the quality and the format of the
 * address of a variant, in the words of IIIF: refuses what is not valid, then
 * measures the request against a source.
 *
 * One side alone (`w,` or `,h`) keeps the ratio of the region, as IIIF does.
 * Without `^` a variant is never larger than its region; with it, no side
 * goes past the larger of 2 000 pixels and twice the longest side of the source.
 */
final readonly class VariantRequestReader
{
    private const int ENLARGEMENT_FLOOR = 2000;

    private const string PERCENTAGE = '(?:0|[1-9]\d{0,2})(?:\.\d{1,6})?';

    /** @var list<string> */
    private const array QUALITIES = ['default', 'color', 'gray', 'bitonal'];

    /** @var list<string> */
    private const array FORMATS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'jp2'];

    /**
     * @throws InvalidVariantRequest
     */
    public function read(string $region, string $size, string $rotation, string $quality, string $format): VariantRequest
    {
        $regionParts = $this->readRegion($region);
        $sizeParts = $this->readSize($size);

        if (1 !== preg_match('/^(!)?((?:0|[1-9]\d*)(?:\.\d{1,2})?)$/', $rotation, $matches) || (float) $matches[2] > 360.0) {
            throw new InvalidVariantRequest(\sprintf('The rotation "%s" is not valid.', $rotation));
        }

        if (!\in_array($quality, self::QUALITIES, true)) {
            throw new InvalidVariantRequest(\sprintf('The quality "%s" is not known.', $quality));
        }

        if (!\in_array($format, self::FORMATS, true)) {
            throw new InvalidVariantRequest(\sprintf('The format "%s" is not served.', $format));
        }

        return new VariantRequest(
            $region,
            $size,
            $rotation,
            $quality,
            $format,
            $regionParts,
            $sizeParts,
            '!' === $matches[1],
            fmod((float) $matches[2], 360.0),
            'gray' === $quality,
        );
    }

    /**
     * @throws InvalidVariantRequest when the request goes out of the source or asks for more than it may
     */
    public function plan(VariantRequest $request, int $sourceWidth, int $sourceHeight): VariantPlan
    {
        [$left, $top, $regionWidth, $regionHeight] = $this->measureRegion($request->regionParts, $sourceWidth, $sourceHeight);
        [$width, $height, $canvasWidth, $canvasHeight] = $this->measureSize($request->sizeParts, $regionWidth, $regionHeight);

        $ceiling = max(self::ENLARGEMENT_FLOOR, 2 * max($sourceWidth, $sourceHeight));

        if (max($canvasWidth ?? $width, $canvasHeight ?? $height) > $ceiling) {
            throw new InvalidVariantRequest(\sprintf('A variant is no larger than %d pixels.', $ceiling));
        }

        return new VariantPlan($left, $top, $regionWidth, $regionHeight, $width, $height, $canvasWidth, $canvasHeight, $request->mirror, $request->angle, $request->grayscale, $request->format);
    }

    /**
     * @return array{kind: string, numbers: list<float|int>}
     */
    private function readRegion(string $region): array
    {
        if ('full' === $region || 'square' === $region) {
            return ['kind' => $region, 'numbers' => []];
        }

        if (1 === preg_match('/^(0|[1-9]\d{0,4}),(0|[1-9]\d{0,4}),([1-9]\d{0,4}),([1-9]\d{0,4})$/', $region, $matches)) {
            return ['kind' => 'pixels', 'numbers' => [(int) $matches[1], (int) $matches[2], (int) $matches[3], (int) $matches[4]]];
        }

        $number = self::PERCENTAGE;

        if (1 === preg_match('/^pct:('.$number.'),('.$number.'),('.$number.'),('.$number.')$/', $region, $matches)) {
            $numbers = [(float) $matches[1], (float) $matches[2], (float) $matches[3], (float) $matches[4]];

            if ($numbers[0] < 100.0 && $numbers[1] < 100.0 && $numbers[2] > 0.0 && $numbers[3] > 0.0 && $numbers[2] <= 100.0 && $numbers[3] <= 100.0) {
                return ['kind' => 'percentages', 'numbers' => $numbers];
            }
        }

        throw new InvalidVariantRequest(\sprintf('The region "%s" is not valid.', $region));
    }

    /**
     * @return array{kind: string, numbers: list<float|int>, enlarge: bool}
     */
    private function readSize(string $size): array
    {
        if (1 !== preg_match('/^(\^!|!\^|\^|!|\*)?(.+)$/', $size, $matches)) {
            throw new InvalidVariantRequest(\sprintf('The size "%s" is not valid.', $size));
        }

        $modifiers = $matches[1];
        $body = $matches[2];
        $enlarge = str_contains($modifiers, '^');
        $keepRatio = str_contains($modifiers, '!');
        $margins = '*' === $modifiers;
        $plain = '' === $modifiers || '^' === $modifiers;
        $number = self::PERCENTAGE;

        if ('max' === $body && $plain) {
            return ['kind' => 'max', 'numbers' => [], 'enlarge' => $enlarge];
        }

        if ($plain && 1 === preg_match('/^pct:('.$number.')$/', $body, $parts) && (float) $parts[1] > 0.0) {
            return ['kind' => 'percentage', 'numbers' => [(float) $parts[1]], 'enlarge' => $enlarge];
        }

        if (1 === preg_match('/^([1-9]\d{0,5}),([1-9]\d{0,5})$/', $body, $parts)) {
            return ['kind' => $keepRatio ? 'fit' : ($margins ? 'margins' : 'exact'), 'numbers' => [(int) $parts[1], (int) $parts[2]], 'enlarge' => $enlarge];
        }

        if ($plain && 1 === preg_match('/^([1-9]\d{0,5}),$/', $body, $parts)) {
            return ['kind' => 'width', 'numbers' => [(int) $parts[1]], 'enlarge' => $enlarge];
        }

        if ($plain && 1 === preg_match('/^,([1-9]\d{0,5})$/', $body, $parts)) {
            return ['kind' => 'height', 'numbers' => [(int) $parts[1]], 'enlarge' => $enlarge];
        }

        // `w,!`: the width asked, the ratio kept. The form the CMS asks of Thelia for the thumbnails of its screens (Thelia
        // understands it), so a Symfony host answers it too: as `w,`, which keeps the ratio.
        if ($plain && 1 === preg_match('/^([1-9]\d{0,5}),!$/', $body, $parts)) {
            return ['kind' => 'width', 'numbers' => [(int) $parts[1]], 'enlarge' => $enlarge];
        }

        throw new InvalidVariantRequest(\sprintf('The size "%s" is not valid.', $size));
    }

    /**
     * @param array{kind: string, numbers: list<float|int>} $parts
     *
     * @return array{int, int, int, int} left, top, width, height
     */
    private function measureRegion(array $parts, int $sourceWidth, int $sourceHeight): array
    {
        $numbers = $parts['numbers'];

        if ('full' === $parts['kind']) {
            return [0, 0, $sourceWidth, $sourceHeight];
        }

        if ('square' === $parts['kind']) {
            $side = min($sourceWidth, $sourceHeight);

            return [intdiv($sourceWidth - $side, 2), intdiv($sourceHeight - $side, 2), $side, $side];
        }

        if ('percentages' === $parts['kind']) {
            $numbers = [
                (int) round($numbers[0] * $sourceWidth / 100),
                (int) round($numbers[1] * $sourceHeight / 100),
                max(1, (int) round($numbers[2] * $sourceWidth / 100)),
                max(1, (int) round($numbers[3] * $sourceHeight / 100)),
            ];
            // A start rounded up to the edge still holds the last column.
            $numbers[0] = min($numbers[0], $sourceWidth - 1);
            $numbers[1] = min($numbers[1], $sourceHeight - 1);
        }

        [$left, $top, $width, $height] = array_map(intval(...), $numbers);

        if ($left >= $sourceWidth || $top >= $sourceHeight) {
            throw new InvalidVariantRequest('The region starts outside the image.');
        }

        return [$left, $top, min($width, $sourceWidth - $left), min($height, $sourceHeight - $top)];
    }

    /**
     * @param array{kind: string, numbers: list<float|int>, enlarge: bool} $parts
     *
     * @return array{int, int, ?int, ?int} width, height, then the canvas of the margins when there are some
     */
    private function measureSize(array $parts, int $regionWidth, int $regionHeight): array
    {
        $numbers = $parts['numbers'];
        $canvas = [null, null];

        switch ($parts['kind']) {
            case 'max':
                $size = [$regionWidth, $regionHeight];
                break;
            case 'percentage':
                $size = [max(1, (int) round($regionWidth * $numbers[0] / 100)), max(1, (int) round($regionHeight * $numbers[0] / 100))];
                break;
            case 'width':
                $size = [(int) $numbers[0], max(1, (int) round($regionHeight * $numbers[0] / $regionWidth))];
                break;
            case 'height':
                $size = [max(1, (int) round($regionWidth * $numbers[0] / $regionHeight)), (int) $numbers[0]];
                break;
            case 'fit':
                $size = $this->fitted((int) $numbers[0], (int) $numbers[1], $regionWidth, $regionHeight);
                break;
            case 'margins':
                $canvas = [(int) $numbers[0], (int) $numbers[1]];
                $size = $this->fitted($canvas[0], $canvas[1], $regionWidth, $regionHeight);
                break;
            default:
                $size = [(int) $numbers[0], (int) $numbers[1]];
        }

        $outer = [$canvas[0] ?? $size[0], $canvas[1] ?? $size[1]];

        if (!$parts['enlarge'] && ($outer[0] > $regionWidth || $outer[1] > $regionHeight)) {
            throw new InvalidVariantRequest('The size is larger than the region: ask it with "^".');
        }

        return [$size[0], $size[1], $canvas[0], $canvas[1]];
    }

    /**
     * @return array{int, int} the region brought as large as it can be inside the box, ratio kept
     */
    private function fitted(int $boxWidth, int $boxHeight, int $regionWidth, int $regionHeight): array
    {
        if ($boxWidth * $regionHeight <= $boxHeight * $regionWidth) {
            return [$boxWidth, max(1, (int) round($regionHeight * $boxWidth / $regionWidth))];
        }

        return [max(1, (int) round($regionWidth * $boxHeight / $regionHeight)), $boxHeight];
    }
}

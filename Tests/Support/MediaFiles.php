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

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Files for the media library made in memory, no binary fixture: a raster of
 * any size in each format, an animated GIF, a minimal WebM, drawings, and files
 * that are not media. Each one is a temporary upload that bears the name it
 * was given; the library moves it, and what a refusal leaves behind goes at
 * the end of the run.
 */
final class MediaFiles
{
    /** @var list<string> */
    private static array $made = [];

    /** @param 'png'|'jpeg'|'gif'|'bmp'|'webp' $format */
    public static function raster(string $format, int $width = 4, int $height = 3, ?string $name = null, bool $noise = false): UploadedFile
    {
        return self::upload(self::rasterBytes($format, $width, $height, $noise), $name ?? 'photo.'.('jpeg' === $format ? 'jpg' : $format));
    }

    /**
     * @param 'png'|'jpeg'|'gif'|'bmp'|'webp' $format
     */
    public static function rasterBytes(string $format, int $width = 4, int $height = 3, bool $noise = false): string
    {
        $image = imagecreatetruecolor($width, $height);

        if (!$image instanceof \GdImage) {
            throw new \RuntimeException('GD cannot make an image.');
        }

        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 120, 40));

        if ($noise) {
            for ($x = 0; $x < $width; ++$x) {
                for ($y = 0; $y < $height; ++$y) {
                    imagesetpixel($image, $x, $y, (int) imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
                }
            }
        }

        ob_start();

        match ($format) {
            'png' => imagepng($image),
            'jpeg' => imagejpeg($image),
            'gif' => imagegif($image),
            'bmp' => imagebmp($image),
            'webp' => imagewebp($image),
        };

        return (string) ob_get_clean();
    }

    /** A GIF of two frames, the second one drawn over the first. */
    public static function animatedGif(int $width = 8, int $height = 6, string $name = 'loop.gif'): UploadedFile
    {
        return self::upload(self::animatedGifBytes($width, $height), $name);
    }

    public static function animatedGifBytes(int $width = 8, int $height = 6): string
    {
        $frames = [];

        foreach ([false, true] as $marked) {
            $image = imagecreate($width, $height);

            if (!$image instanceof \GdImage) {
                throw new \RuntimeException('GD cannot make an image.');
            }

            imagecolorallocate($image, 255, 255, 255);
            $black = (int) imagecolorallocate($image, 0, 0, 0);

            if ($marked) {
                imagefilledrectangle($image, 0, 0, intdiv($width, 2), intdiv($height, 2), $black);
            }

            ob_start();
            imagegif($image);
            $frames[] = (string) ob_get_clean();
        }

        // Header, screen descriptor and palette of the first frame, then the
        // image of each frame behind its own control block.
        $palette = 6 + 7 + 3 * (2 << (\ord($frames[0][10]) & 0x07));
        $gif = substr($frames[0], 0, $palette)."\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00";

        foreach ($frames as $frame) {
            $start = (int) strpos($frame, "\x2C", $palette);
            $gif .= "\x21\xF9\x04\x00\x0A\x00\x00\x00".substr($frame, $start, -1);
        }

        return $gif.';';
    }

    public static function svg(string $content, string $name = 'logo.svg'): UploadedFile
    {
        return self::upload($content, $name);
    }

    /** The smallest WebM libmagic reads: an EBML header whose DocType is `webm`. */
    public static function webm(string $name = 'clip.webm'): UploadedFile
    {
        return self::upload("\x1A\x45\xDF\xA3\x9F\x42\x82\x84webm\x42\x87\x81\x04\x42\x85\x81\x02\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\xF7\x81\x01", $name);
    }

    public static function mp4(string $name = 'clip.mp4'): UploadedFile
    {
        return self::upload(Mp4Videos::bytes(), $name);
    }

    public static function quickTime(string $name = 'IMG_0001.MOV'): UploadedFile
    {
        return self::upload(QuickTimeVideos::bytes(), $name);
    }

    public static function pdf(string $name = 'paper.pdf'): UploadedFile
    {
        return self::upload(MinimalPdf::of('A page'), $name);
    }

    public static function text(string $name = 'faux.mp4', string $content = 'this is only text'): UploadedFile
    {
        return self::upload($content, $name);
    }

    public static function upload(string $bytes, string $name): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cms-media-');
        file_put_contents($path, $bytes);

        if ([] === self::$made) {
            register_shutdown_function(static function (): void {
                foreach (self::$made as $path) {
                    if (is_file($path)) {
                        unlink($path);
                    }
                }
            });
        }

        self::$made[] = $path;

        return new UploadedFile($path, $name, null, null, true);
    }
}

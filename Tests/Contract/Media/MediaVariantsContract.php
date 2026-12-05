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

namespace OpenStudio\CmsBundle\Tests\Contract\Media;

use OpenStudio\CmsBundle\Media\Library\MediaAddresses;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;

/**
 * The contract of the variants of an image: how the request of a variant is
 * read (region, size, rotation, quality, format), what is refused, how far an
 * image may be enlarged, and what is stored on the first request and removed
 * with the file. Written once for every adapter that serves the addresses of
 * `MediaAddresses`; the host asks the request through its kernel.
 *
 * The source is a plain 200 x 150 picture of one colour, or a 40 x 30 picture
 * in four colours when the orientation matters.
 */
trait MediaVariantsContract
{
    private const int SOURCE_WIDTH = 200;

    private const int SOURCE_HEIGHT = 150;

    /** The colour of the source, red, green, blue. */
    private const string SOURCE_COLOUR = 'c87828';

    /** The most variants kept for one image. */
    private const int VARIANT_CEILING = 100;

    /** The library of the host, holding no record. Always the same object in a test. */
    abstract protected function library(): MediaLibrary;

    /** The answer of the host to a GET of this path, its content readable even when it is a stream. */
    abstract protected function respond(string $path): Response;

    /**
     * The variants the host keeps for a record, one entry per stored file, in any
     * form that tells two variants apart; empty when it keeps none.
     *
     * @return list<string>
     */
    abstract protected function storedVariants(int $record): array;

    /** Puts these bytes in the place of every variant stored for the record. */
    abstract protected function replaceStoredVariants(int $record, string $bytes): void;

    /**
     * @return iterable<string, array{string, int, int}> a region, the size of what is cut out of the 200 x 150 source
     */
    public static function acceptedRegions(): iterable
    {
        yield 'full' => ['full', 200, 150];
        yield 'square' => ['square', 150, 150];
        yield 'pixels' => ['10,10,50,40', 50, 40];
        yield 'percentages' => ['pct:10,10,50,40', 100, 60];
        yield 'percentage with a decimal' => ['pct:10.5,10,50,40', 100, 60];
        yield 'last column' => ['199,0,10,10', 1, 10];
        yield 'last percent' => ['pct:99,0,10,10', 2, 15];
        yield 'everything in percentages' => ['pct:0,0,100,100', 200, 150];
        yield 'overflowing to the right is cut at the edge' => ['150,0,100,100', 50, 100];
        yield 'overflowing on both sides is cut at the edge' => ['pct:50,50,100,100', 100, 75];
        yield 'larger than the image is cut at the edge' => ['0,0,1000,1000', 200, 150];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedRegions(): iterable
    {
        yield 'negative value' => ['-1,0,10,10'];
        yield 'negative percentage' => ['pct:-1,0,10,10'];
        yield 'zero width' => ['0,0,0,10'];
        yield 'zero height' => ['0,0,10,0'];
        yield 'zero percentage width' => ['pct:0,0,0,10'];
        yield 'leading zero' => ['01,0,10,10'];
        yield 'more than five digits' => ['123456,0,10,10'];
        yield 'a decimal in pixels' => ['1.5,0,10,10'];
        yield 'starts at the right edge' => ['200,0,10,10'];
        yield 'starts at the bottom edge' => ['0,150,10,10'];
        yield 'starts at 100 percent' => ['pct:100,0,10,10'];
        yield 'extent above 100 percent' => ['pct:0,0,101,10'];
        yield 'three values' => ['10,10,50'];
        yield 'five values' => ['10,10,50,40,1'];
        yield 'not a region' => ['a'];
    }

    /**
     * @return iterable<string, array{string, int, int}> a size, the size of the variant cut from the 200 x 150 source
     */
    public static function acceptedSizes(): iterable
    {
        yield 'max' => ['max', 200, 150];
        yield 'percentage' => ['pct:50', 100, 75];
        yield '100 percent' => ['pct:100', 200, 150];
        yield 'width and height' => ['100,75', 100, 75];
        yield 'width and height smaller than the source in both' => ['20,15', 20, 15];
        yield 'one pixel' => ['1,1', 1, 1];
        // One side alone (`100,`, `,75`) is left out: Thelia gives a square where IIIF keeps the ratio.
        yield 'keeping the ratio' => ['!100,100', 100, 75];
        yield 'keeping the ratio asked as the source' => ['!200,150', 200, 150];
        yield 'margins' => ['*100,100', 100, 100];
        yield 'margins as large as the source' => ['*200,150', 200, 150];
        yield 'enlarged by percentage' => ['^pct:200', 400, 300];
        yield 'enlarged keeping the ratio' => ['^!500,500', 500, 375];
        yield 'both modifiers in the other order' => ['!^100,100', 100, 75];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedSizes(): iterable
    {
        yield 'zero' => ['0'];
        yield 'zero width' => ['0,'];
        yield 'zero percentage' => ['pct:0'];
        yield 'zero height' => ['100,0'];
        yield 'zero both' => ['0,0'];
        yield 'leading zero on the width' => ['01,'];
        yield 'leading zero with a height' => ['01,75'];
        yield 'enlarge twice' => ['^^100,'];
        yield 'keep the ratio twice' => ['!!100,75'];
        yield 'margins with one side' => ['*100,'];
        yield 'margins on the height alone' => ['*,75'];
        yield 'margins with max' => ['*max'];
        yield 'margins with a percentage' => ['*pct:50'];
        yield 'one number without comma' => ['100'];
        yield 'negative' => ['-5,'];
        yield 'decimal' => ['100.5,'];
        yield 'three values' => ['100,75,5'];
        yield 'not a size' => ['abc'];
    }

    /**
     * @return iterable<string, array{string, int, int}> a size that asks for more than the source has, the status, then 0 or the width
     */
    public static function enlargements(): iterable
    {
        yield 'a width larger than the source' => ['201,150', 400, 0];
        yield 'a height larger than the source' => ['200,151', 400, 0];
        yield 'the size of the source' => ['200,150', 200, 200];
        yield 'one pixel less' => ['199,150', 200, 199];
        yield 'a percentage above 100' => ['pct:150', 400, 0];
        yield 'margins larger than the source' => ['*210,150', 400, 0];
        yield 'enlarged to 2 000 pixels' => ['^2000,1500', 200, 2000];
        yield 'enlarged past 2 000 pixels' => ['^2001,1500', 400, 0];
        yield 'enlarged in height past 2 000 pixels' => ['^1500,2001', 400, 0];
        yield 'enlarged by percentage' => ['^pct:300', 200, 600];
    }

    /**
     * @return iterable<string, array{string, int}> a rotation, the width of the variant of the 200 x 150 source
     */
    public static function acceptedRotations(): iterable
    {
        yield 'none' => ['0', 200];
        yield 'quarter turn' => ['90', 150];
        yield 'half turn' => ['180', 200];
        yield 'three quarters' => ['270', 150];
        yield 'full turn' => ['360', 200];
        yield 'mirrored, no turn' => ['!0', 200];
        yield 'mirrored quarter turn' => ['!90', 150];
        yield 'mirrored full turn' => ['!360', 200];
        yield 'two decimals' => ['12.25', 228];
        yield 'one decimal' => ['45.5', 248];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedRotations(): iterable
    {
        yield 'above 360' => ['361'];
        yield 'just above 360' => ['360.01'];
        yield 'negative' => ['-1'];
        yield 'three decimals' => ['12.345'];
        yield 'leading zero' => ['01'];
        yield 'double zero' => ['00'];
        yield 'no digit before the point' => ['.5'];
        yield 'no digit after the point' => ['5.'];
        yield 'bang alone' => ['!'];
        yield 'bang twice' => ['!!90'];
        yield 'bang behind' => ['90!'];
        yield 'exponent' => ['1e1'];
        yield 'not a number' => ['a'];
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}> a rotation, the colour of the corners (top left, top right, bottom left, bottom right) of a four-coloured picture
     */
    public static function orientations(): iterable
    {
        yield 'none' => ['0', 'ff0000', '00ff00', '0000ff', 'ffff00'];
        yield 'quarter turn is clockwise' => ['90', '0000ff', 'ff0000', 'ffff00', '00ff00'];
        yield 'half turn' => ['180', 'ffff00', '0000ff', '00ff00', 'ff0000'];
        yield 'three quarters' => ['270', '00ff00', 'ffff00', 'ff0000', '0000ff'];
        yield 'full turn' => ['360', 'ff0000', '00ff00', '0000ff', 'ffff00'];
        yield 'mirror is left to right' => ['!0', '00ff00', 'ff0000', 'ffff00', '0000ff'];
        yield 'mirror then quarter turn' => ['!90', 'ffff00', '00ff00', '0000ff', 'ff0000'];
        yield 'mirror then half turn' => ['!180', '0000ff', 'ffff00', 'ff0000', '00ff00'];
    }

    /**
     * @return iterable<string, array{string, bool}> a quality, whether it turns the colours to grey
     */
    public static function acceptedQualities(): iterable
    {
        yield 'default' => ['default', false];
        yield 'color' => ['color', false];
        yield 'gray' => ['gray', true];
        yield 'bitonal' => ['bitonal', false];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedQualities(): iterable
    {
        yield 'sepia' => ['sepia'];
        yield 'capitals' => ['Gray'];
        yield 'native' => ['native'];
    }

    /**
     * @return iterable<string, array{string, string}> a format, the MIME type the variant is sent as
     */
    public static function acceptedFormats(): iterable
    {
        yield 'jpg' => ['jpg', 'image/jpeg'];
        yield 'jpeg' => ['jpeg', 'image/jpeg'];
        yield 'png' => ['png', 'image/png'];
        yield 'gif' => ['gif', 'image/gif'];
        yield 'webp' => ['webp', 'image/webp'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedFormats(): iterable
    {
        yield 'bmp' => ['bmp'];
        yield 'tif' => ['tif'];
        yield 'avif' => ['avif'];
        yield 'svg' => ['svg'];
    }

    #[DataProvider('acceptedRegions')]
    public function testARegionIsReadFromTheRequest(string $region, int $width, int $height): void
    {
        $photo = $this->aPhoto();

        $response = $this->variant($photo, region: $region);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([$width, $height], $this->sizeOf($response));
    }

    #[DataProvider('refusedRegions')]
    public function testARegionThatIsNotValidIsRefusedAndWritesNothing(string $region): void
    {
        $photo = $this->aPhoto();

        $response = $this->variant($photo, region: $region);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $this->storedVariants($photo->id));
    }

    public function testASquareRegionIsTakenFromTheMiddleOfTheLongerSide(): void
    {
        $photo = $this->aFourColouredPicture();

        $response = $this->variant($photo, region: 'square');

        self::assertSame([30, 30], $this->sizeOf($response));
        self::assertSame(['ff0000', '00ff00', '0000ff', 'ffff00'], $this->cornersOf($response));
    }

    #[DataProvider('acceptedSizes')]
    public function testASizeIsReadFromTheRequest(string $size, int $width, int $height): void
    {
        $photo = $this->aPhoto();

        $response = $this->variant($photo, size: $size);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([$width, $height], $this->sizeOf($response));
    }

    #[DataProvider('refusedSizes')]
    public function testASizeThatIsNotValidIsRefusedAndWritesNothing(string $size): void
    {
        $photo = $this->aPhoto();

        $response = $this->variant($photo, size: $size);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $this->storedVariants($photo->id));
    }

    #[DataProvider('enlargements')]
    public function testWithoutTheEnlargeModifierASizeAboveTheSourceIsRefusedAndWithItTheCeilingIs2000Pixels(string $size, int $status, int $width): void
    {
        $photo = $this->aPhoto();

        $response = $this->variant($photo, size: $size);

        self::assertSame($status, $response->getStatusCode());

        if (200 === $status) {
            self::assertSame($width, $this->sizeOf($response)[0]);
        } else {
            self::assertSame([], $this->storedVariants($photo->id), 'A refusal writes nothing.');
        }
    }

    public function testTheCeilingOfAnEnlargementIsTwiceTheSourceWhenThatIsMoreThan2000Pixels(): void
    {
        $wide = $this->library()->store(MediaFiles::upload(MediaFiles::rasterBytes('png', 1500, 20), 'wide.png'), 'Wide', 'fr_FR');

        $atTheCeiling = $this->variant($wide, size: '^3000,40');
        $pastIt = $this->variant($wide, size: '^3001,40');

        self::assertSame(200, $atTheCeiling->getStatusCode());
        self::assertSame([3000, 40], $this->sizeOf($atTheCeiling));
        self::assertSame(400, $pastIt->getStatusCode());
    }

    #[DataProvider('acceptedRotations')]
    public function testARotationIsReadFromTheRequest(string $rotation, int $width): void
    {
        $photo = $this->aPhoto();

        $response = $this->variant($photo, rotation: $rotation);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($width, $this->sizeOf($response)[0]);
    }

    #[DataProvider('refusedRotations')]
    public function testARotationThatIsNotValidIsRefusedAndWritesNothing(string $rotation): void
    {
        $photo = $this->aPhoto();

        $response = $this->variant($photo, rotation: $rotation);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $this->storedVariants($photo->id));
    }

    #[DataProvider('orientations')]
    public function testARotationTurnsClockwiseAndABangMirrorsLeftToRight(string $rotation, string $topLeft, string $topRight, string $bottomLeft, string $bottomRight): void
    {
        $picture = $this->aFourColouredPicture();

        $response = $this->variant($picture, rotation: $rotation);

        self::assertSame([$topLeft, $topRight, $bottomLeft, $bottomRight], $this->cornersOf($response));
    }

    #[DataProvider('acceptedQualities')]
    public function testOnlyTheGrayQualityChangesTheColours(string $quality, bool $turnsGrey): void
    {
        $photo = $this->aPhoto();

        $response = $this->variant($photo, quality: $quality);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([self::SOURCE_WIDTH, self::SOURCE_HEIGHT], $this->sizeOf($response));
        [$red, $green, $blue] = $this->colourAtTheMiddleOf($response);

        if ($turnsGrey) {
            self::assertTrue($red === $green && $green === $blue, 'The three channels are equal.');
            self::assertNotSame(self::SOURCE_COLOUR, \sprintf('%02x%02x%02x', $red, $green, $blue));
        } else {
            self::assertSame(self::SOURCE_COLOUR, \sprintf('%02x%02x%02x', $red, $green, $blue));
        }
    }

    #[DataProvider('refusedQualities')]
    public function testAQualityThatIsNotKnownIsRefusedAndWritesNothing(string $quality): void
    {
        $photo = $this->aPhoto();

        $response = $this->variant($photo, quality: $quality);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $this->storedVariants($photo->id));
    }

    #[DataProvider('acceptedFormats')]
    public function testAFormatIsReadFromTheRequest(string $format, string $mimeType): void
    {
        $photo = $this->aPhoto();

        $response = $this->variant($photo, format: $format);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($mimeType, $response->headers->get('Content-Type'));
        self::assertSame($mimeType, $this->decode($response)['mime']);
        self::assertSame([self::SOURCE_WIDTH, self::SOURCE_HEIGHT], $this->sizeOf($response));
    }

    #[DataProvider('refusedFormats')]
    public function testAFormatThatIsNotServedIsRefusedAndWritesNothing(string $format): void
    {
        $photo = $this->aPhoto();

        $response = $this->variant($photo, format: $format);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $this->storedVariants($photo->id));
    }

    public function testAVariantIsStoredAtItsFirstRequestAndNotAgain(): void
    {
        $photo = $this->aPhoto();
        self::assertSame([], $this->storedVariants($photo->id));

        $first = $this->variant($photo, size: '50,40');
        $afterTheFirst = $this->storedVariants($photo->id);
        $second = $this->variant($photo, size: '50,40');
        $afterTheSecond = $this->storedVariants($photo->id);
        $another = $this->variant($photo, size: '60,40');

        self::assertCount(1, $afterTheFirst);
        self::assertSame($afterTheFirst, $afterTheSecond);
        self::assertCount(2, $this->storedVariants($photo->id));
        self::assertSame($first->getContent(), $second->getContent());
        self::assertSame([60, 40], $this->sizeOf($another));
    }

    public function testASecondRequestIsServedFromTheStoreAndNotMadeAgain(): void
    {
        $photo = $this->aPhoto();
        $this->variant($photo, size: '50,40');
        $marker = MediaFiles::rasterBytes('png', 7, 5);

        $this->replaceStoredVariants($photo->id, $marker);
        $again = $this->variant($photo, size: '50,40');

        self::assertSame(200, $again->getStatusCode());
        self::assertSame($marker, $again->getContent());
    }

    public function testTheVariantsOfAnImageAreKeptUpToAHundredAndTheNextOnesAreServedAndNotKept(): void
    {
        $photo = $this->aPhoto();

        for ($width = 1; $width <= self::VARIANT_CEILING; ++$width) {
            self::assertSame(200, $this->variant($photo, size: $width.',10')->getStatusCode(), 'Width '.$width);
        }

        self::assertCount(self::VARIANT_CEILING, $this->storedVariants($photo->id));

        $beyond = $this->variant($photo, size: '101,10');
        $evenFurther = $this->variant($photo, size: '102,10');

        self::assertSame([101, 10], $this->sizeOf($beyond));
        self::assertSame([102, 10], $this->sizeOf($evenFurther));
        self::assertCount(self::VARIANT_CEILING, $this->storedVariants($photo->id));
    }

    public function testTheCeilingOfAHundredVariantsIsPerImage(): void
    {
        $full = $this->aPhoto();
        $other = $this->aPhoto();

        for ($width = 1; $width <= self::VARIANT_CEILING + 1; ++$width) {
            $this->variant($full, size: $width.',10');
        }

        $this->variant($other, size: '50,10');

        self::assertCount(self::VARIANT_CEILING, $this->storedVariants($full->id));
        self::assertCount(1, $this->storedVariants($other->id));
    }

    public function testARefusedRequestLeavesTheStoredVariantsAsTheyWere(): void
    {
        $photo = $this->aPhoto();
        $this->variant($photo, size: '50,40');
        $before = $this->storedVariants($photo->id);

        foreach ([['region', '-1,0,10,10'], ['size', '0'], ['rotation', '361'], ['quality', 'sepia'], ['format', 'bmp']] as [$part, $value]) {
            self::assertSame(400, $this->variant($photo, ...[$part => $value])->getStatusCode(), $part);
        }

        self::assertSame($before, $this->storedVariants($photo->id));
    }

    public function testReplacingTheFileRemovesTheOldFileAndTheStoredVariants(): void
    {
        $library = $this->library();
        $photo = $this->aPhoto();
        $oldFile = (string) $library->pathOf($photo);
        self::assertSame([self::SOURCE_WIDTH, self::SOURCE_HEIGHT], $this->sizeOf($this->variant($photo)));
        $this->variant($photo, rotation: '90');
        self::assertCount(2, $this->storedVariants($photo->id));

        $replaced = $library->replace($photo->id, MediaFiles::upload(MediaFiles::rasterBytes('png', 100, 80), 'new.png'), 'fr_FR');

        self::assertSame($photo->id, $replaced->id);
        self::assertFileDoesNotExist($oldFile);
        self::assertSame([], $this->storedVariants($photo->id));
        $after = $this->variant($replaced, size: 'max');
        self::assertSame([100, 80], $this->sizeOf($after), 'The same address now gives the new picture.');
    }

    public function testDeletingTheRecordRemovesItsFileAndItsStoredVariants(): void
    {
        $library = $this->library();
        $photo = $this->aPhoto();
        $file = (string) $library->pathOf($photo);
        $this->variant($photo, size: '50,40');
        $this->variant($photo, quality: 'gray');
        self::assertFileExists($file);
        self::assertCount(2, $this->storedVariants($photo->id));

        self::assertTrue($library->delete($photo->id));

        self::assertFileDoesNotExist($file);
        self::assertSame([], $this->storedVariants($photo->id));
        self::assertSame(404, $this->variant($photo)->getStatusCode(), 'The address is gone with the record.');
    }

    private function aPhoto(): MediaRecord
    {
        return $this->library()->store(
            MediaFiles::upload(MediaFiles::rasterBytes('png', self::SOURCE_WIDTH, self::SOURCE_HEIGHT), 'photo.png'),
            'Photo',
            'fr_FR',
        );
    }

    /** 40 x 30: red top left, green top right, blue bottom left, yellow bottom right. */
    private function aFourColouredPicture(): MediaRecord
    {
        $image = imagecreatetruecolor(40, 30);
        self::assertInstanceOf(\GdImage::class, $image);

        foreach ([[255, 0, 0], [0, 255, 0], [0, 0, 255], [255, 255, 0]] as $quarter => [$red, $green, $blue]) {
            $left = ($quarter % 2) * 20;
            $top = intdiv($quarter, 2) * 15;
            imagefilledrectangle($image, $left, $top, $left + 19, $top + 14, (int) imagecolorallocate($image, $red, $green, $blue));
        }

        ob_start();
        imagepng($image);

        return $this->library()->store(MediaFiles::upload((string) ob_get_clean(), 'quarters.png'), 'Quarters', 'fr_FR');
    }

    private function variant(MediaRecord $record, string $region = 'full', string $size = 'max', string $rotation = '0', string $quality = 'default', string $format = 'png'): Response
    {
        return $this->respond(MediaAddresses::image($record->id, $format, $region, $size, $rotation, $quality));
    }

    /**
     * @return array{0: int, 1: int, mime: string}
     */
    private function decode(Response $response): array
    {
        $size = getimagesizefromstring((string) $response->getContent());
        self::assertIsArray($size, 'The answer is a picture.');

        return ['mime' => $size['mime'], 0 => $size[0], 1 => $size[1]];
    }

    /**
     * @return array{int, int}
     */
    private function sizeOf(Response $response): array
    {
        $size = $this->decode($response);

        return [$size[0], $size[1]];
    }

    /**
     * @return array{int, int, int}
     */
    private function colourAtTheMiddleOf(Response $response): array
    {
        $image = imagecreatefromstring((string) $response->getContent());
        self::assertInstanceOf(\GdImage::class, $image);
        $colour = imagecolorat($image, intdiv(imagesx($image), 2), intdiv(imagesy($image), 2));

        return [($colour >> 16) & 255, ($colour >> 8) & 255, $colour & 255];
    }

    /**
     * @return list<string> the colour, in hexadecimal, three pixels in from each corner: top left, top right, bottom left, bottom right
     */
    private function cornersOf(Response $response): array
    {
        $image = imagecreatefromstring((string) $response->getContent());
        self::assertInstanceOf(\GdImage::class, $image);
        $right = imagesx($image) - 3;
        $bottom = imagesy($image) - 3;
        $corners = [];

        foreach ([[2, 2], [$right, 2], [2, $bottom], [$right, $bottom]] as [$x, $y]) {
            $colour = imagecolorat($image, $x, $y);
            $corners[] = \sprintf('%02x%02x%02x', ($colour >> 16) & 255, ($colour >> 8) & 255, $colour & 255);
        }

        return $corners;
    }
}

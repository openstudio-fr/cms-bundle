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

namespace App\Tests\Media;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Media\Library\MediaAddresses;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaLibrary;
use OpenStudio\CmsBundle\Tests\Contract\Media\MediaServingContract;
use OpenStudio\CmsBundle\Tests\Contract\Media\MediaVariantsContract;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The addresses of the media library on a Symfony application: the variants
 * of an image made by liip/imagine-bundle and kept below `variants/` in the
 * media directory, the drawings and the videos sent as stored. The requests go
 * through the kernel of the application, routes and headers included.
 */
final class DbalMediaVariantsTest extends KernelTestCase
{
    use MediaServingContract;
    use MediaVariantsContract;

    private ?MediaLibrary $library = null;

    protected function setUp(): void
    {
        $this->library = null;

        $this->connection()->executeStatement('DELETE FROM '.DbalMediaLibrary::TABLE);
        $this->emptyTheDirectory();
    }

    protected function tearDown(): void
    {
        $this->emptyTheDirectory();

        parent::tearDown();
    }

    protected function library(): MediaLibrary
    {
        $library = self::getContainer()->get('test.'.MediaLibrary::class);
        self::assertInstanceOf(DbalMediaLibrary::class, $library);

        return $this->library ??= $library;
    }

    protected function respond(string $path): Response
    {
        self::bootKernel();
        $response = self::$kernel?->handle(Request::create('http://localhost'.$path), HttpKernelInterface::MAIN_REQUEST, true);
        self::assertInstanceOf(Response::class, $response);

        if ($response instanceof BinaryFileResponse) {
            $plain = new Response((string) file_get_contents($response->getFile()->getPathname()), $response->getStatusCode());
            $plain->headers->replace($response->headers->all());

            return $plain;
        }

        return $response;
    }

    /**
     * One entry per file below the folder of the image, the path from that folder.
     */
    protected function storedVariants(int $record): array
    {
        $folder = $this->directory().'/variants/'.$record;

        if (!is_dir($folder)) {
            return [];
        }

        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile()) {
                $found[] = substr($file->getPathname(), \strlen($folder) + 1);
            }
        }

        sort($found);

        return $found;
    }

    protected function replaceStoredVariants(int $record, string $bytes): void
    {
        foreach ($this->storedVariants($record) as $variant) {
            file_put_contents($this->directory().'/variants/'.$record.'/'.$variant, $bytes);
        }
    }

    protected function withoutFile(int $record): void
    {
        $this->connection()->update(DbalMediaLibrary::TABLE, ['file_name' => null], ['id' => $record]);
    }

    public function testTheVariantsLieBelowTheFolderOfTheImageUnderTheWordsOfTheAddress(): void
    {
        $photo = $this->library()->store(MediaFiles::raster('png', 200, 150), 'Photo', 'fr_FR');

        self::assertSame(200, $this->respond('/image-library/'.$photo->id.'/pct:10,10,50,40/50,/!90/gray.webp')->getStatusCode());

        self::assertSame(['pct:10,10,50,40/50,/!90/gray.webp'], $this->storedVariants($photo->id));
    }

    public function testTheFolderOfTheVariantsGoesWhenTheLastImageDoes(): void
    {
        $photo = $this->library()->store(MediaFiles::raster('png'), 'Photo', 'fr_FR');
        $this->respond('/image-library/'.$photo->id.'/full/max/0/default.png');

        $this->library()->delete($photo->id);

        self::assertFalse(is_dir($this->directory().'/variants'));
        self::assertSame([], $this->storedFilesOf());
    }

    public function testASingleSideKeepsTheRatioOfTheRegion(): void
    {
        $photo = $this->library()->store(MediaFiles::raster('png', 200, 150), 'Photo', 'fr_FR');

        $wide = getimagesizefromstring((string) $this->respond('/image-library/'.$photo->id.'/full/100,/0/default.png')->getContent());
        $high = getimagesizefromstring((string) $this->respond('/image-library/'.$photo->id.'/full/,60/0/default.png')->getContent());

        self::assertIsArray($wide);
        self::assertIsArray($high);
        self::assertSame([100, 75], [$wide[0], $wide[1]]);
        self::assertSame([80, 60], [$high[0], $high[1]]);
    }

    public function testTheWidthAskedWithABangKeepsTheRatioAsTheThumbnailsOfTheScreensAskIt(): void
    {
        $photo = $this->library()->store(MediaFiles::raster('png', 200, 150), 'Photo', 'fr_FR');

        $response = $this->respond('/image-library/'.$photo->id.'/full/100,!/0/default.png');
        $size = getimagesizefromstring((string) $response->getContent());

        self::assertSame(200, $response->getStatusCode());
        self::assertIsArray($size);
        self::assertSame([100, 75], [$size[0], $size[1]]);
        self::assertSame(400, $this->respond('/image-library/'.$photo->id.'/full/,100!/0/default.png')->getStatusCode(), 'The bang after a height alone is no size.');
    }

    public function testAVideoIsSentUnderItsOwnType(): void
    {
        $quickTime = $this->library()->store(MediaFiles::quickTime(), 'Clip', 'fr_FR');
        $webm = $this->library()->store(MediaFiles::webm(), 'Clip', 'fr_FR');

        self::assertSame('video/quicktime', $this->respond(MediaAddresses::video($quickTime->id))->headers->get('Content-Type'));
        self::assertSame('video/webm', $this->respond(MediaAddresses::video($webm->id))->headers->get('Content-Type'));
    }

    public function testTheMarginsAreWhiteAndThePictureStaysInTheMiddle(): void
    {
        $photo = $this->library()->store(MediaFiles::raster('png', 200, 150), 'Photo', 'fr_FR');

        $image = imagecreatefromstring((string) $this->respond(MediaAddresses::image($photo->id, 'png', size: '*100,100'))->getContent());

        self::assertInstanceOf(\GdImage::class, $image);
        self::assertSame([100, 100], [imagesx($image), imagesy($image)]);
        self::assertSame(0xFFFFFF, imagecolorat($image, 50, 3));
        self::assertSame(0xFFFFFF, imagecolorat($image, 50, 96));
        self::assertSame(0xC87828, imagecolorat($image, 50, 50));
    }

    public function testAClearPixelBecomesWhiteInAJpegAndStaysClearInAPng(): void
    {
        $source = imagecreatetruecolor(20, 20);
        self::assertInstanceOf(\GdImage::class, $source);
        imagealphablending($source, false);
        imagesavealpha($source, true);
        imagefill($source, 0, 0, (int) imagecolorallocatealpha($source, 0, 0, 0, 127));
        ob_start();
        imagepng($source);
        $photo = $this->library()->store(MediaFiles::upload((string) ob_get_clean(), 'clear.png'), 'Clear', 'fr_FR');

        $jpeg = imagecreatefromstring((string) $this->respond(MediaAddresses::image($photo->id, 'jpg'))->getContent());
        $png = imagecreatefromstring((string) $this->respond(MediaAddresses::image($photo->id, 'png'))->getContent());

        self::assertInstanceOf(\GdImage::class, $jpeg);
        self::assertInstanceOf(\GdImage::class, $png);
        $colour = imagecolorat($jpeg, 10, 10);
        self::assertGreaterThan(250, ($colour >> 16) & 255);
        self::assertGreaterThan(250, $colour & 255);
        self::assertSame(127, (imagecolorat($png, 10, 10) >> 24) & 127);
    }

    /**
     * @return iterable<string, array{string, string}> what the contracts leave out: a region or a size to refuse
     */
    public static function furtherRefusals(): iterable
    {
        yield 'percentage region of zero height' => ['region', 'pct:0,0,10,0'];
        yield 'height alone with a leading zero' => ['size', ',075'];
        yield 'height alone of zero' => ['size', ',0'];
        yield 'ratio kept on max' => ['size', '!max'];
        yield 'ratio kept on a percentage' => ['size', '!pct:50'];
        yield 'ratio kept on one side' => ['size', '!100,'];
    }

    #[DataProvider('furtherRefusals')]
    public function testWhatTheContractsLeaveOutIsRefusedAndWritesNothing(string $part, string $value): void
    {
        $photo = $this->library()->store(MediaFiles::raster('png', 200, 150), 'Photo', 'fr_FR');
        $address = [$part => $value];

        $response = $this->respond(MediaAddresses::image($photo->id, 'png', ...$address));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $this->storedVariants($photo->id));
    }

    public function testASquareIsTakenFromTheMiddleOfAWidePicture(): void
    {
        $image = imagecreatetruecolor(40, 30);
        self::assertInstanceOf(\GdImage::class, $image);
        imagefilledrectangle($image, 0, 0, 4, 29, (int) imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, 5, 0, 34, 29, (int) imagecolorallocate($image, 0, 255, 0));
        imagefilledrectangle($image, 35, 0, 39, 29, (int) imagecolorallocate($image, 0, 0, 255));
        ob_start();
        imagepng($image);
        $bands = $this->library()->store(MediaFiles::upload((string) ob_get_clean(), 'bands.png'), 'Bands', 'fr_FR');

        $square = imagecreatefromstring((string) $this->respond(MediaAddresses::image($bands->id, 'png', region: 'square'))->getContent());

        self::assertInstanceOf(\GdImage::class, $square);
        self::assertSame([0x00FF00, 0x00FF00], [imagecolorat($square, 0, 0), imagecolorat($square, 29, 29)]);
    }

    public function testAPercentageRegionIsRoundedAndNeverStartsOutsideThePicture(): void
    {
        $photo = $this->library()->store(MediaFiles::raster('png', 200, 150), 'Photo', 'fr_FR');

        $rounded = getimagesizefromstring((string) $this->respond(MediaAddresses::image($photo->id, 'png', region: 'pct:0,0,50.25,100'))->getContent());
        $edge = getimagesizefromstring((string) $this->respond(MediaAddresses::image($photo->id, 'png', region: 'pct:99.9,0,10,10'))->getContent());

        self::assertIsArray($rounded);
        self::assertIsArray($edge);
        self::assertSame(101, $rounded[0]);
        self::assertSame(1, $edge[0]);
    }

    public function testARecordWhoseDimensionsAreNotKnownIsReadFromItsFile(): void
    {
        $photo = $this->library()->store(MediaFiles::raster('png', 200, 150), 'Photo', 'fr_FR');
        $this->connection()->update(DbalMediaLibrary::TABLE, ['width' => null, 'height' => null], ['id' => $photo->id]);

        $response = $this->respond(MediaAddresses::image($photo->id, 'png', size: '50,'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([50, 38], \array_slice((array) getimagesizefromstring((string) $response->getContent()), 0, 2));
    }

    public function testWidthAndHeightGiveExactlyThatSizeWhateverTheRatio(): void
    {
        $photo = $this->library()->store(MediaFiles::raster('png', 200, 150), 'Photo', 'fr_FR');

        $response = $this->respond(MediaAddresses::image($photo->id, 'png', size: '100,100'));

        self::assertSame([100, 100], \array_slice((array) getimagesizefromstring((string) $response->getContent()), 0, 2));
    }

    public function testJpeg2000IsRefusedWhenTheDriverCannotWriteIt(): void
    {
        $photo = $this->library()->store(MediaFiles::raster('png'), 'Photo', 'fr_FR');

        self::assertSame(400, $this->respond('/image-library/'.$photo->id.'/full/max/0/default.jp2')->getStatusCode());
    }

    /**
     * @return list<string>
     */
    private function storedFilesOf(): array
    {
        return is_dir($this->directory()) ? array_values(array_diff(scandir($this->directory()) ?: [], ['.', '..'])) : [];
    }

    private function emptyTheDirectory(): void
    {
        $this->remove($this->directory(), false);
    }

    private function remove(string $folder, bool $self): void
    {
        if (!is_dir($folder)) {
            return;
        }

        foreach (array_diff(scandir($folder) ?: [], ['.', '..']) as $entry) {
            is_dir($folder.'/'.$entry) ? $this->remove($folder.'/'.$entry, true) : unlink($folder.'/'.$entry);
        }

        if ($self) {
            rmdir($folder);
        }
    }

    private function directory(): string
    {
        $directory = self::getContainer()->getParameter('openstudio_cms.media_directory');
        self::assertIsString($directory);
        self::assertStringStartsWith(sys_get_temp_dir(), $directory);

        return $directory;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}

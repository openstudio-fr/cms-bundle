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
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;

/**
 * The contract of what the host answers at the addresses of `MediaAddresses`:
 * which requests are not found, how a drawing and a video are served, and the
 * headers that matter to a browser. Written once for every adapter that serves
 * those addresses. The variants themselves are in `MediaVariantsContract`.
 *
 * The cache policy is only held to what a browser needs to revalidate: a
 * record keeps its address when its file is replaced, so the contract does not
 * ask a long, immutable cache.
 */
trait MediaServingContract
{
    private const string DRAWING = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="1" height="1"/></svg>';

    /** The library of the host, holding no record. Always the same object in a test. */
    abstract protected function library(): MediaLibrary;

    /** The answer of the host to a GET of this path, its content readable even when it is a stream. */
    abstract protected function respond(string $path): Response;

    /**
     * @return list<string>
     */
    abstract protected function storedVariants(int $record): array;

    /** The record stays, its file is gone: what a record the library holds with no file is. */
    abstract protected function withoutFile(int $record): void;

    /**
     * @return iterable<string, array{string}>
     */
    public static function videoKinds(): iterable
    {
        yield 'MP4' => ['mp4'];
        yield 'QuickTime' => ['mov'];
        yield 'WebM' => ['webm'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rasterFormats(): iterable
    {
        yield 'png' => ['png'];
        yield 'jpg' => ['jpg'];
        yield 'jpeg' => ['jpeg'];
        yield 'gif' => ['gif'];
        yield 'webp' => ['webp'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formatsOfAPicture(): iterable
    {
        yield from self::rasterFormats();
        yield 'svg' => ['svg'];
    }

    /**
     * @return iterable<string, array{string}> what is asked of a record that is no image
     */
    public static function imageRequests(): iterable
    {
        yield 'the whole picture' => ['full/max/0/default.png'];
        yield 'a variant' => ['full/50,40/0/gray.jpg'];
        yield 'a drawing address' => ['full/max/0/default.svg'];
    }

    public function testAnUnknownImageIsNotFound(): void
    {
        self::assertSame(404, $this->respond(MediaAddresses::image(2_000_000_000, 'png'))->getStatusCode());
        self::assertSame(404, $this->respond(MediaAddresses::image(2_000_000_000, 'svg'))->getStatusCode());
        self::assertSame(404, $this->respond(MediaAddresses::image(2_000_000_000, 'jpg', 'square', '50,40', '90', 'gray'))->getStatusCode());
    }

    public function testAnUnknownVideoIsNotFound(): void
    {
        self::assertSame(404, $this->respond(MediaAddresses::video(2_000_000_000))->getStatusCode());
    }

    public function testADeletedRecordIsNotFoundAsAnImageAndAsAVideo(): void
    {
        $library = $this->library();
        $photo = $library->store(MediaFiles::raster('png'), 'Gone', 'fr_FR');
        $clip = $library->store(MediaFiles::mp4(), 'Gone clip', 'fr_FR');
        self::assertSame(200, $this->respond((string) MediaAddresses::of($photo))->getStatusCode());
        self::assertSame(200, $this->respond((string) MediaAddresses::of($clip))->getStatusCode());

        $library->delete($photo->id);
        $library->delete($clip->id);

        self::assertSame(404, $this->respond(MediaAddresses::image($photo->id, 'png'))->getStatusCode());
        self::assertSame(404, $this->respond(MediaAddresses::video($clip->id))->getStatusCode());
    }

    public function testARecordWithNoFileIsNotFoundAsAnImageAndAsAVideo(): void
    {
        $record = $this->library()->store(MediaFiles::raster('png'), 'Emptied', 'fr_FR');
        $this->withoutFile($record->id);

        self::assertNull($this->library()->find($record->id)?->fileName);
        self::assertSame(404, $this->respond(MediaAddresses::image($record->id, 'png'))->getStatusCode());
        self::assertSame(404, $this->respond(MediaAddresses::image($record->id, 'svg'))->getStatusCode());
        self::assertSame(404, $this->respond(MediaAddresses::image($record->id, 'jpg', 'square', '50,40', '90', 'gray'))->getStatusCode());
        self::assertSame(404, $this->respond(MediaAddresses::video($record->id))->getStatusCode());
        self::assertSame([], $this->storedVariants($record->id));
    }

    #[DataProvider('imageRequests')]
    public function testAVideoAskedAsAnImageIsNotFound(string $tail): void
    {
        $clip = $this->library()->store(MediaFiles::mp4(), 'Clip', 'fr_FR');

        $response = $this->respond('/image-library/'.$clip->id.'/'.$tail);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame([], $this->storedVariants($clip->id));
    }

    public function testAnImageAskedAsAVideoIsNotFound(): void
    {
        $library = $this->library();
        $photo = $library->store(MediaFiles::raster('png'), 'Photo', 'fr_FR');
        $drawing = $library->store(MediaFiles::svg(self::DRAWING), 'Drawing', 'fr_FR');

        self::assertSame(404, $this->respond(MediaAddresses::video($photo->id))->getStatusCode());
        self::assertSame(404, $this->respond(MediaAddresses::video($drawing->id))->getStatusCode());
    }

    public function testADrawingIsServedAsStoredUnderSvg(): void
    {
        $drawing = $this->library()->store(MediaFiles::svg(self::DRAWING), 'Drawing', 'fr_FR');
        $stored = (string) file_get_contents((string) $this->library()->pathOf($drawing));

        $response = $this->respond(MediaAddresses::image($drawing->id, 'svg'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($stored, $response->getContent());
        self::assertSame($stored, $this->respond((string) MediaAddresses::of($drawing))->getContent());
    }

    public function testADrawingKeepsItsFileWhateverSizeIsAsked(): void
    {
        $drawing = $this->library()->store(MediaFiles::svg(self::DRAWING), 'Drawing', 'fr_FR');
        $stored = (string) file_get_contents((string) $this->library()->pathOf($drawing));

        $response = $this->respond(MediaAddresses::image($drawing->id, 'svg', size: '50,'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($stored, $response->getContent());
    }

    #[DataProvider('rasterFormats')]
    public function testADrawingAskedInAnotherFormatIsRefused(string $format): void
    {
        $drawing = $this->library()->store(MediaFiles::svg(self::DRAWING), 'Drawing', 'fr_FR');

        $response = $this->respond(MediaAddresses::image($drawing->id, $format));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $this->storedVariants($drawing->id));
    }

    public function testARasterAskedAsSvgIsRefused(): void
    {
        $photo = $this->library()->store(MediaFiles::raster('png'), 'Photo', 'fr_FR');

        $response = $this->respond(MediaAddresses::image($photo->id, 'svg'));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $this->storedVariants($photo->id));
    }

    public function testServingADrawingStoresNoVariant(): void
    {
        $drawing = $this->library()->store(MediaFiles::svg(self::DRAWING), 'Drawing', 'fr_FR');

        $this->respond(MediaAddresses::image($drawing->id, 'svg'));
        $this->respond(MediaAddresses::image($drawing->id, 'svg', size: '50,'));

        self::assertSame([], $this->storedVariants($drawing->id));
    }

    #[DataProvider('videoKinds')]
    public function testAVideoIsServedAsStoredUnderItsAddress(string $kind): void
    {
        $clip = $this->library()->store($this->video($kind), 'Clip', 'fr_FR');
        $stored = (string) file_get_contents((string) $this->library()->pathOf($clip));

        $response = $this->respond(MediaAddresses::video($clip->id));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($stored, $response->getContent());
        self::assertSame([], $this->storedVariants($clip->id));
    }

    public function testAnMp4VideoIsSentAsVideoMp4AndNotSniffed(): void
    {
        $clip = $this->library()->store(MediaFiles::mp4(), 'Clip', 'fr_FR');

        $response = $this->respond(MediaAddresses::video($clip->id));

        self::assertSame('video/mp4', $response->headers->get('Content-Type'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    #[DataProvider('formatsOfAPicture')]
    public function testAPictureIsSentUnderItsOwnTypeAndNotSniffed(string $format): void
    {
        $record = 'svg' === $format
            ? $this->library()->store(MediaFiles::svg(self::DRAWING), 'Drawing', 'fr_FR')
            : $this->library()->store(MediaFiles::raster('png'), 'Photo', 'fr_FR');
        $types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];

        $response = $this->respond(MediaAddresses::image($record->id, $format));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($types[$format], $response->headers->get('Content-Type'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function testADrawingIsSentUnderASandboxPolicy(): void
    {
        $drawing = $this->library()->store(MediaFiles::svg(self::DRAWING), 'Drawing', 'fr_FR');

        $response = $this->respond(MediaAddresses::image($drawing->id, 'svg'));

        self::assertSame('sandbox', trim((string) $response->headers->get('Content-Security-Policy')));
    }

    public function testNothingButADrawingNeedsASandboxPolicy(): void
    {
        $photo = $this->library()->store(MediaFiles::raster('png'), 'Photo', 'fr_FR');

        $response = $this->respond(MediaAddresses::image($photo->id, 'png'));

        self::assertFalse($response->headers->has('Content-Security-Policy'));
    }

    /**
     * @return iterable<string, array{string}> what is served: a picture, one of its variants, a drawing, a video
     */
    public static function servedThings(): iterable
    {
        yield 'a picture' => ['picture'];
        yield 'a variant' => ['variant'];
        yield 'a drawing' => ['drawing'];
        yield 'a video' => ['video'];
    }

    #[DataProvider('servedThings')]
    public function testWhatIsServedCanBeKeptAndRevalidatedByTheBrowser(string $thing): void
    {
        $response = $this->respond($this->addressOf($thing));

        self::assertSame(200, $response->getStatusCode());
        self::assertTrue($response->headers->has('ETag') || $response->headers->has('Last-Modified'), 'A validator.');
        self::assertStringNotContainsString('no-store', (string) $response->headers->get('Cache-Control'), 'The browser may keep it and ask again.');
    }

    #[DataProvider('servedThings')]
    public function testTheValidatorOfTheSameFileDoesNotChangeBetweenTwoRequests(string $thing): void
    {
        $address = $this->addressOf($thing);

        $first = $this->respond($address);
        // The validators go by the second.
        sleep(1);
        $second = $this->respond($address);

        self::assertSame($first->headers->get('ETag'), $second->headers->get('ETag'));
        self::assertSame($first->headers->get('Last-Modified'), $second->headers->get('Last-Modified'));
    }

    private function addressOf(string $thing): string
    {
        $library = $this->library();

        return match ($thing) {
            'picture' => MediaAddresses::image($library->store(MediaFiles::raster('png'), 'Photo', 'fr_FR')->id, 'png'),
            'variant' => MediaAddresses::image($library->store(MediaFiles::raster('png', 60, 40), 'Photo', 'fr_FR')->id, 'jpg', 'full', '30,20', '0', 'gray'),
            'drawing' => (string) MediaAddresses::of($library->store(MediaFiles::svg(self::DRAWING), 'Drawing', 'fr_FR')),
            'video' => (string) MediaAddresses::of($library->store(MediaFiles::mp4(), 'Clip', 'fr_FR')),
            default => throw new \InvalidArgumentException($thing),
        };
    }

    private function video(string $kind): UploadedFile
    {
        return match ($kind) {
            'mp4' => MediaFiles::mp4(),
            'mov' => MediaFiles::quickTime(),
            'webm' => MediaFiles::webm(),
            default => throw new \InvalidArgumentException($kind),
        };
    }
}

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

use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Serves the addresses of `MediaAddresses`: an image at
 * `/image-library/{id}/{region}/{size}/{rotation}/{quality}.{format}`, a video
 * at `/video-library/{id}.mp4`. A drawing is sent as stored; a raster is made
 * into the variant asked, kept at the first request.
 *
 * What is sent may be kept and checked again by the browser, but never for
 * good: replacing the file of a record keeps its address.
 */
#[AsController]
final readonly class MediaController
{
    private const string CACHE_CONTROL = 'max-age=0, must-revalidate, private';

    private const array MIME_TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'jp2' => 'image/jp2'];

    public function __construct(
        private MediaLibrary $library,
        private VariantRequestReader $reader,
        private ImagineVariantFactory $factory,
        private VariantStore $store,
    ) {
    }

    public function image(int $id, string $region, string $size, string $rotation, string $quality, string $format): Response
    {
        [$record, $path] = $this->fileOf($id);

        if ($record->isVideo()) {
            throw new NotFoundHttpException('This record is a video.');
        }

        if ($record->isSvg()) {
            if ('svg' !== $format) {
                throw new BadRequestHttpException('A drawing is served as svg only.');
            }

            return $this->file($path, 'image/svg+xml', sandbox: true);
        }

        if ('svg' === $format) {
            throw new BadRequestHttpException('This picture is not a drawing.');
        }

        try {
            $request = $this->reader->read($region, $size, $rotation, $quality, $format);

            if (!$this->factory->canWrite($request->format)) {
                throw new InvalidVariantRequest(\sprintf('This host does not write "%s".', $format));
            }

            $kept = $this->store->find($id, $request);

            if (null === $kept) {
                [$width, $height] = $this->dimensionsOf($record, $path);
                $bytes = $this->factory->make($path, (string) $record->mimeType, $this->reader->plan($request, $width, $height));
                $kept = $this->store->keep($id, $request, $bytes);
            }
        } catch (InvalidVariantRequest $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }

        if (null !== $kept) {
            return $this->file($kept, self::MIME_TYPES[$request->format]);
        }

        // The ceiling of the image is reached: served, not kept.
        $response = new Response($bytes);
        $response->setLastModified(new \DateTimeImmutable('@'.(int) filemtime($path)));

        return $this->described($response, self::MIME_TYPES[$request->format]);
    }

    public function video(int $id): Response
    {
        [$record, $path] = $this->fileOf($id);

        if (!$record->isVideo()) {
            throw new NotFoundHttpException('This record is not a video.');
        }

        return $this->file($path, (string) $record->mimeType);
    }

    /**
     * @return array{MediaRecord, string} the record and its file
     */
    private function fileOf(int $id): array
    {
        $record = $this->library->find($id);
        $path = null === $record ? null : $this->library->pathOf($record);

        if (null === $record || null === $path || !is_file($path)) {
            throw new NotFoundHttpException('No such file.');
        }

        return [$record, $path];
    }

    /**
     * @return array{int, int}
     */
    private function dimensionsOf(MediaRecord $record, string $path): array
    {
        if (null !== $record->width && null !== $record->height && $record->width > 0 && $record->height > 0) {
            return [$record->width, $record->height];
        }

        $size = @getimagesize($path);

        if (false === $size) {
            throw new InvalidVariantRequest('The picture cannot be read.');
        }

        return [$size[0], $size[1]];
    }

    private function file(string $path, string $mimeType, bool $sandbox = false): BinaryFileResponse
    {
        $response = new BinaryFileResponse($path, 200, [], false, null, false, true);

        return $this->described($response, $mimeType, $sandbox);
    }

    /**
     * @template T of Response
     *
     * @param T $response
     *
     * @return T
     */
    private function described(Response $response, string $mimeType, bool $sandbox = false): Response
    {
        $response->headers->set('Content-Type', $mimeType);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', self::CACHE_CONTROL);

        if ($sandbox) {
            $response->headers->set('Content-Security-Policy', 'sandbox');
        }

        return $response;
    }
}

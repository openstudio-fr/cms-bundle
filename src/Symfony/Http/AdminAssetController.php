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

namespace OpenStudio\CmsBundle\Symfony\Http;

use OpenStudio\CmsBundle\Http\Admin\AdminAssetSource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The scripts, stylesheets and images of the screens, read from `assets/` of the back-office templates of the bundle.
 *
 * Public, on `/cms/admin-assets/{path}` outside `/admin/cms`: the guard of the screens asks a right per section, and
 * a stylesheet is no screen. Only a file that exists under that folder, with an extension of the list; the version is
 * in the query of the address, so the answer is kept for a year.
 */
#[AsController]
final readonly class AdminAssetController
{
    /** The types served: nothing else leaves the folder. */
    private const array TYPES = [
        'js' => 'text/javascript',
        'css' => 'text/css',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    public function __invoke(string $path): Response
    {
        $file = self::resolve($path);
        $response = new BinaryFileResponse($file, 200, ['Content-Type' => self::TYPES[strtolower(pathinfo($file, \PATHINFO_EXTENSION))]], false);
        $response->setPublic();
        $response->setMaxAge(31536000);
        $response->headers->addCacheControlDirective('immutable');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    private static function resolve(string $path): string
    {
        $segments = explode('/', $path);

        // A dot at the start of a segment is a dotfile, or a way up: neither is served.
        foreach ($segments as $segment) {
            if ('' === $segment || str_starts_with($segment, '.') || str_contains($segment, "\0") || str_contains($segment, '\\')) {
                throw new NotFoundHttpException();
            }
        }

        if (!isset(self::TYPES[strtolower(pathinfo($path, \PATHINFO_EXTENSION))])) {
            throw new NotFoundHttpException();
        }

        $root = realpath(AdminAssetSource::directory().'/assets');
        $file = false === $root ? false : realpath($root.'/'.$path);

        if (false === $file || !is_file($file) || !str_starts_with($file, $root.\DIRECTORY_SEPARATOR)) {
            throw new NotFoundHttpException();
        }

        return $file;
    }
}

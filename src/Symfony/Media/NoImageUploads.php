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

use OpenStudio\CmsBundle\Media\Admin\ImageUploads;
use OpenStudio\CmsBundle\Media\Admin\MediaUpload;
use OpenStudio\CmsBundle\Media\Admin\MediaUploadRefusal;

/**
 * A Symfony host has no media intake yet: every file is refused and nothing is stored. The page form offers no upload
 * field there, so this is never reached from a screen.
 */
final readonly class NoImageUploads implements ImageUploads
{
    public function add(array $files, string $locale, bool $imagesOnly = false): MediaUpload
    {
        return new MediaUpload([], array_map(
            static fn ($file): array => ['name' => $file->getClientOriginalName(), 'refusal' => MediaUploadRefusal::Failed],
            $files,
        ));
    }
}

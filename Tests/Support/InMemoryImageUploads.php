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

use OpenStudio\CmsBundle\Media\Admin\ImageUploads;
use OpenStudio\CmsBundle\Media\Admin\MediaUpload;
use OpenStudio\CmsBundle\Media\Admin\MediaUploadRefusal;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;

/**
 * The media intake of the page form in memory: a JPEG, PNG or WebP file by its name is stored, anything else is refused.
 */
final class InMemoryImageUploads implements ImageUploads
{
    private int $last = 0;

    public function add(array $files, string $locale, bool $imagesOnly = false): MediaUpload
    {
        $stored = [];
        $refused = [];

        foreach ($files as $file) {
            $extension = strtolower($file->getClientOriginalExtension());

            if (!\in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $refused[] = ['name' => $file->getClientOriginalName(), 'refusal' => MediaUploadRefusal::Format];

                continue;
            }

            $stored[] = new MediaRecord(++$this->last, $file->getClientOriginalName(), 'image/'.('jpg' === $extension ? 'jpeg' : $extension), null, null, null, false, []);
        }

        return new MediaUpload($stored, $refused);
    }
}

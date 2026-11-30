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

namespace OpenStudio\CmsBundle\Media\Admin;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * What the page form asks of the media intake: store the images an editor sent with the form. A host whose library has
 * no intake yet refuses them, and its form offers no upload field.
 */
interface ImageUploads
{
    /**
     * @param list<UploadedFile> $files
     */
    public function add(array $files, string $locale, bool $imagesOnly = false): MediaUpload;
}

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

use OpenStudio\CmsBundle\Media\Admin\ImageUploads;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * What the page form asks of the media intake when an editor sends images with it: nothing sent stores nothing, and a
 * file that is no image is refused by name and stored nowhere, whatever the host.
 */
trait ImageUploadsContract
{
    abstract protected function uploads(): ImageUploads;

    abstract protected function locale(): string;

    public function testNothingSentStoresNothing(): void
    {
        $answer = $this->uploads()->add([], $this->locale(), imagesOnly: true);

        self::assertSame([], $answer->stored);
        self::assertSame([], $answer->refused);
    }

    public function testAFileThatIsNoImageIsRefusedByNameAndStoredNowhere(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cms-image-upload-');
        file_put_contents($path, "Not an image\n");

        try {
            $answer = $this->uploads()->add([new UploadedFile($path, 'notes.txt', null, \UPLOAD_ERR_OK, true)], $this->locale(), imagesOnly: true);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }

        self::assertSame([], $answer->stored);
        self::assertSame(['notes.txt'], array_column($answer->refused, 'name'));
    }
}

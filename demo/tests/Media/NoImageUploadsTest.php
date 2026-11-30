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

use OpenStudio\CmsBundle\Media\Admin\ImageUploads;
use OpenStudio\CmsBundle\Media\Admin\MediaUploadRefusal;
use OpenStudio\CmsBundle\Symfony\Media\NoImageUploads;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use TheliaCMS\Tests\Contract\Media\ImageUploadsContract;

/**
 * A Symfony host has no media intake yet: the port refuses every file, and the page form offers no upload field.
 */
final class NoImageUploadsTest extends TestCase
{
    use ImageUploadsContract;

    public function testEveryFileIsRefusedAsFailedWhateverItIs(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cms-image-upload-');
        file_put_contents($path, 'x');

        try {
            $answer = $this->uploads()->add([new UploadedFile($path, 'photo.png', 'image/png', \UPLOAD_ERR_OK, true)], 'fr_FR', imagesOnly: true);
        } finally {
            unlink($path);
        }

        self::assertSame([], $answer->stored);
        self::assertSame(MediaUploadRefusal::Failed, $answer->refused[0]['refusal']);
    }

    protected function uploads(): ImageUploads
    {
        return new NoImageUploads();
    }

    protected function locale(): string
    {
        return 'fr_FR';
    }
}

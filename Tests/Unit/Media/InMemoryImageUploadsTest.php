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

namespace OpenStudio\CmsBundle\Tests\Unit\Media;

use OpenStudio\CmsBundle\Media\Admin\ImageUploads;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use OpenStudio\CmsBundle\Tests\Contract\Media\ImageUploadsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryImageUploads;

/**
 * The double of the media intake of the page form plays the same contract as the adapters.
 */
final class InMemoryImageUploadsTest extends TestCase
{
    use ImageUploadsContract;

    public function testAnImageIsStoredAndTheOtherFileOfTheSameSendingIsRefused(): void
    {
        $paths = [];

        foreach (['photo.PNG', 'notes.txt'] as $name) {
            $paths[$name] = (string) tempnam(sys_get_temp_dir(), 'cms-image-upload-');
        }

        try {
            $answer = $this->uploads()->add(array_map(static fn (string $name): UploadedFile => new UploadedFile($paths[$name], $name, null, \UPLOAD_ERR_OK, true), array_keys($paths)), 'fr_FR', imagesOnly: true);
        } finally {
            array_map('unlink', $paths);
        }

        self::assertSame(['photo.PNG'], array_map(static fn ($record): ?string => $record->fileName, $answer->stored));
        self::assertSame(['notes.txt'], array_column($answer->refused, 'name'), 'One refused file never costs the others.');
    }

    protected function uploads(): ImageUploads
    {
        return new InMemoryImageUploads();
    }

    protected function locale(): string
    {
        return 'fr_FR';
    }
}

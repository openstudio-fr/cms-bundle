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

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The variants kept on disk, one file per request below
 * `{media directory}/variants/{id}/{region}/{size}/{rotation}/{quality}.{format}`:
 * written at the first request, up to a ceiling per image, and removed with
 * the file of the image.
 */
final readonly class VariantStore
{
    /** The most variants kept for one image. */
    public const int CEILING = 100;

    private const string FOLDER = 'variants';

    public function __construct(
        #[Autowire('%openstudio_cms.media_directory%')]
        private string $directory,
    ) {
    }

    /** The file of the variant, null when it is not kept. */
    public function find(int $record, VariantRequest $request): ?string
    {
        $path = $this->folderOf($record).'/'.$request->relativePath();

        return is_file($path) ? $path : null;
    }

    /**
     * @return string|null the file written, null when the image already has a hundred variants
     */
    public function keep(int $record, VariantRequest $request, string $bytes): ?string
    {
        if ($this->count($record) >= self::CEILING) {
            return null;
        }

        $path = $this->folderOf($record).'/'.$request->relativePath();
        $folder = \dirname($path);

        if (!is_dir($folder) && !@mkdir($folder, 0o775, true) && !is_dir($folder)) {
            throw new \RuntimeException(\sprintf('The directory "%s" of the variants cannot be created.', $folder));
        }

        // Written aside then moved, so that a request that comes in between never reads half a file.
        $partial = $folder.'/.partial-'.bin2hex(random_bytes(6));
        file_put_contents($partial, $bytes);
        rename($partial, $path);

        return $path;
    }

    /** Removes every variant of the image, and the folder of the variants when it holds nothing else. */
    public function forget(int $record): void
    {
        $folder = $this->folderOf($record);

        if (is_dir($folder)) {
            $this->remove($folder);
        }

        @rmdir($this->directory.'/'.self::FOLDER);
    }

    private function count(int $record): int
    {
        $folder = $this->folderOf($record);

        if (!is_dir($folder)) {
            return 0;
        }

        $count = 0;

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile() && !str_starts_with($file->getFilename(), '.partial-')) {
                ++$count;
            }
        }

        return $count;
    }

    private function folderOf(int $record): string
    {
        return $this->directory.'/'.self::FOLDER.'/'.$record;
    }

    private function remove(string $folder): void
    {
        foreach (array_diff(scandir($folder) ?: [], ['.', '..']) as $entry) {
            $path = $folder.'/'.$entry;
            is_dir($path) && !is_link($path) ? $this->remove($path) : @unlink($path);
        }

        @rmdir($folder);
    }
}

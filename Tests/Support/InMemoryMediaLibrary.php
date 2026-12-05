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

use OpenStudio\CmsBundle\Media\Library\MediaCriteria;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaNotFoundException;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use OpenStudio\CmsBundle\Media\Library\MediaTexts;
use OpenStudio\CmsBundle\Media\Library\UnsupportedMediaException;
use OpenStudio\CmsBundle\Media\MediaOrder;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The media library held in memory, for the unit tests of the code that reads
 * it: records in an array, files in a temporary directory the double owns and
 * removes with itself. It stores rasters and the three video types; a drawing
 * is outside what it does.
 */
final class InMemoryMediaLibrary implements MediaLibrary
{
    private const array EXTENSIONS = [
        'image/bmp' => 'bmp',
        'image/gif' => 'gif',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/webm' => 'webm',
    ];

    private int $lastId = 0;

    /** @var array<int, MediaRecord> */
    private array $records = [];

    private readonly string $directory;

    public function __construct(private readonly InMemoryMediaTags $tags)
    {
        $directory = sys_get_temp_dir().'/cms-media-library-'.bin2hex(random_bytes(6));
        mkdir($directory, 0o700, true);
        $this->directory = $directory;
    }

    public function __destruct()
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function store(File $file, ?string $title, string $locale): MediaRecord
    {
        $read = $this->read($file);
        $id = ++$this->lastId;

        $record = new MediaRecord($id, $this->keep($file, $read['extension']), $read['mimeType'], $read['width'], $read['height'], $read['weight'], false, []);
        $this->records[$id] = $this->withTitle($record, $locale, $title ?? $this->submittedName($file));

        return $this->records[$id];
    }

    public function replace(int $id, File $file, string $locale): MediaRecord
    {
        $record = $this->records[$id] ?? throw new MediaNotFoundException($id);
        $read = $this->read($file);
        $former = $record->fileName;

        $replaced = new MediaRecord($id, $this->keep($file, $read['extension']), $read['mimeType'], $read['width'], $read['height'], $read['weight'], $record->decorative, $record->texts);

        if (null !== $former && is_file($this->directory.'/'.$former)) {
            unlink($this->directory.'/'.$former);
        }

        if (null === $replaced->textsIn($locale)->title) {
            $replaced = $this->withTitle($replaced, $locale, $this->submittedName($file));
        }

        return $this->records[$id] = $replaced;
    }

    public function describe(int $id, string $locale, MediaTexts $texts): void
    {
        $record = $this->records[$id] ?? throw new MediaNotFoundException($id);

        $written = [$locale => $texts] + $record->texts;

        if (null === $texts->title && null === $texts->alt && null === $texts->caption) {
            unset($written[$locale]);
        }

        $this->records[$id] = $this->rebuilt($record, ['texts' => $written]);
    }

    public function markDecorative(int $id, bool $decorative): void
    {
        $record = $this->records[$id] ?? throw new MediaNotFoundException($id);

        $this->records[$id] = $this->rebuilt($record, ['decorative' => $decorative]);
    }

    public function delete(int $id): bool
    {
        $record = $this->records[$id] ?? null;

        if (!$record instanceof MediaRecord) {
            return false;
        }

        if (null !== $record->fileName && is_file($this->directory.'/'.$record->fileName)) {
            unlink($this->directory.'/'.$record->fileName);
        }

        unset($this->records[$id]);
        $this->tags->forget($id);

        return true;
    }

    public function find(int $id): ?MediaRecord
    {
        return $this->records[$id] ?? null;
    }

    public function findMany(array $ids): array
    {
        $found = [];

        foreach ($ids as $id) {
            if (isset($this->records[$id])) {
                $found[$id] = $this->records[$id];
            }
        }

        return $found;
    }

    public function findByFileName(string $fileName): ?MediaRecord
    {
        foreach ($this->records as $record) {
            if ($record->fileName === $fileName) {
                return $record;
            }
        }

        return null;
    }

    public function pathOf(MediaRecord $record): ?string
    {
        return null === $record->fileName ? null : $this->directory.'/'.$record->fileName;
    }

    public function matching(array $ids, MediaCriteria $criteria): array
    {
        $matching = [];

        foreach (array_unique($ids) as $id) {
            $record = $this->records[$id] ?? null;

            if ($record instanceof MediaRecord && $this->holds($record, $criteria)) {
                $matching[] = $id;
            }
        }

        return $matching;
    }

    public function ordered(array $ids, MediaOrder $order, string $locale, string $fallbackLocale, int $offset, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        $records = array_values($this->findMany(array_values(array_unique($ids))));

        usort($records, fn (MediaRecord $a, MediaRecord $b): int => match ($order) {
            MediaOrder::Newest => $b->id <=> $a->id,
            MediaOrder::Oldest => $a->id <=> $b->id,
            MediaOrder::Weight => [$b->weight ?? -1, $b->id] <=> [$a->weight ?? -1, $a->id],
            MediaOrder::Title => strcmp($this->titleOf($a, $locale, $fallbackLocale), $this->titleOf($b, $locale, $fallbackLocale)) ?: $a->id <=> $b->id,
        });

        return array_map(static fn (MediaRecord $record): int => $record->id, \array_slice($records, max(0, $offset), $limit));
    }

    private function titleOf(MediaRecord $record, string $locale, string $fallbackLocale): string
    {
        foreach ([$locale, $fallbackLocale] as $candidate) {
            $title = trim($record->textsIn($candidate)->title ?? '');

            if ('' !== $title) {
                return $title;
            }
        }

        return (string) $record->fileName;
    }

    private function holds(MediaRecord $record, MediaCriteria $criteria): bool
    {
        if (null !== $criteria->video && $criteria->video !== $record->isVideo()) {
            return false;
        }

        if (null !== $criteria->decorative && $criteria->decorative !== $record->decorative) {
            return false;
        }

        if (null !== $criteria->text && !$this->says($record, $criteria->text)) {
            return false;
        }

        if (null !== $criteria->undescribedIn) {
            $alt = trim($record->textsIn($criteria->undescribedIn)->alt ?? '');

            if ($record->decorative || $record->isVideo() || '' !== $alt) {
                return false;
            }
        }

        return true;
    }

    private function says(MediaRecord $record, string $text): bool
    {
        foreach ($record->texts as $texts) {
            foreach ([$texts->title, $texts->alt, $texts->caption] as $said) {
                if (null !== $said && false !== mb_stripos($said, $text)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * What is read from a file before anything is written, so that a refused
     * file leaves nothing behind.
     *
     * @return array{mimeType: string, extension: string, width: ?int, height: ?int, weight: int}
     */
    private function read(File $file): array
    {
        $mimeType = (new \finfo(\FILEINFO_MIME_TYPE))->file($file->getPathname());

        if (!\is_string($mimeType) || !isset(self::EXTENSIONS[$mimeType])) {
            throw new UnsupportedMediaException(\sprintf('Unsupported media type: %s.', \is_string($mimeType) ? $mimeType : 'unknown'));
        }

        $weight = (int) filesize($file->getPathname());

        if (\in_array($mimeType, MediaRecord::VIDEO_TYPES, true)) {
            return ['mimeType' => $mimeType, 'extension' => self::EXTENSIONS[$mimeType], 'width' => null, 'height' => null, 'weight' => $weight];
        }

        $size = @getimagesize($file->getPathname());

        if (false === $size) {
            throw new UnsupportedMediaException('The submitted file is not a readable image.');
        }

        if (image_type_to_mime_type($size[2]) !== $mimeType) {
            throw new UnsupportedMediaException('The content of the submitted file does not match its type.');
        }

        return ['mimeType' => $mimeType, 'extension' => self::EXTENSIONS[$mimeType], 'width' => $size[0], 'height' => $size[1], 'weight' => $weight];
    }

    private function keep(File $file, string $extension): string
    {
        $name = bin2hex(random_bytes(10)).'.'.$extension;
        $file->move($this->directory, $name);

        return $name;
    }

    private function submittedName(File $file): string
    {
        return $file instanceof UploadedFile ? $file->getClientOriginalName() : $file->getFilename();
    }

    private function withTitle(MediaRecord $record, string $locale, string $title): MediaRecord
    {
        $texts = $record->textsIn($locale);

        return $this->rebuilt($record, ['texts' => [$locale => new MediaTexts($title, $texts->alt, $texts->caption)] + $record->texts]);
    }

    /**
     * @param array{texts?: array<string, MediaTexts>, decorative?: bool} $changes
     */
    private function rebuilt(MediaRecord $record, array $changes): MediaRecord
    {
        return new MediaRecord($record->id, $record->fileName, $record->mimeType, $record->width, $record->height, $record->weight, $changes['decorative'] ?? $record->decorative, $changes['texts'] ?? $record->texts);
    }
}

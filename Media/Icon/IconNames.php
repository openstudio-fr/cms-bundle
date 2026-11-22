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

namespace TheliaCMS\Media\Icon;

use OpenStudio\CmsBundle\Media\Icon\IconFileFinder;
use OpenStudio\CmsBundle\Media\Icon\IconNameRows;
use OpenStudio\CmsBundle\Media\Icon\IconNameTakenException;
use OpenStudio\CmsBundle\Media\Icon\InvalidIconNameException;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The names the SVGs of the library answer to as icons (`cms_icon`).
 *
 * The rows of `cms_icon` are read and written through the storage port
 * (IconNameRows); the images are read through the media library. A row whose image is gone (the library deletes without any
 * event) is ignored when read, and replaced by the next image that takes its
 * name.
 *
 * The live names and their files are read once and kept, like the icons of
 * the theme (`ThemeIcons`): `KnownIcons::isKnown()` is asked for every icon of
 * every page drawn, and a query each time would cost more than the drawing.
 * The memory lives as long as the service: one request under PHP-FPM, and
 * until the next `reset()` in a worker, which the container calls between two
 * messages. Every write of the class empties it.
 *
 * Every write that changes what `cms:<name>` draws empties its entry of the
 * cache of ux-icons.
 */
final class IconNames implements IconFileFinder, ResetInterface
{
    /** @var array<string, string>|null */
    private ?array $files = null;

    public function __construct(
        private readonly IconCacheInvalidator $cache,
        private readonly MediaLibrary $library,
        private readonly IconNameRows $rows,
    ) {
    }

    public function fileOf(string $name): ?string
    {
        if (!IconName::isValid($name)) {
            return null;
        }

        return $this->filesByName()[$name] ?? null;
    }

    /**
     * Whether an image of the library answers to the name: a row whose image
     * is gone does not hold its name, as for `fileOf`.
     */
    public function isTaken(string $name): bool
    {
        return isset($this->filesByName()[$name]);
    }

    /**
     * @return list<string> names of the icons whose image is still in the library, alphabetical
     */
    public function names(): array
    {
        return array_map(strval(...), array_keys($this->filesByName()));
    }

    /**
     * @return array<string, string> the file of each icon whose image is still in the library, by name
     */
    public function filesByName(): array
    {
        if (null === $this->files) {
            $rows = $this->rows->all();
            $records = $this->library->findMany(array_values($rows));
            $files = [];

            foreach ($rows as $name => $imageId) {
                $record = $records[$imageId] ?? null;
                $path = null === $record || '' === (string) $record->fileName ? null : $this->library->pathOf($record);

                if (null !== $path) {
                    $files[(string) $name] = $path;
                }
            }

            $this->files = $files;
        }

        return $this->files;
    }

    public function reset(): void
    {
        $this->files = null;
    }

    /**
     * @return array<int, string> the name of each image of the library that has one, by image id
     */
    public function namesByImage(): array
    {
        $rows = $this->rows->all();
        $records = $this->library->findMany(array_values($rows));
        $names = [];

        foreach ($rows as $name => $imageId) {
            if (isset($records[$imageId])) {
                $names[$imageId] = (string) $name;
            }
        }

        return $names;
    }

    public function nameOf(int $imageId): ?string
    {
        return $this->rows->nameOf($imageId);
    }

    /**
     * Gives a name to an image, and takes away the one it had.
     *
     * @throws InvalidIconNameException
     * @throws IconNameTakenException   when another image of the library answers to the name
     */
    public function assign(int $imageId, string $name): void
    {
        if (!IconName::isValid($name)) {
            throw new InvalidIconNameException(\sprintf('"%s" is not a valid icon name.', $name));
        }

        $this->files = null;

        $holderId = $this->rows->holderOf($name);

        // A row whose image is gone does not hold its name.
        if (null !== $holderId && null === $this->library->find($holderId)) {
            $this->rows->removeName($name);
            $holderId = null;
        }

        if (null !== $holderId && $holderId !== $imageId) {
            throw new IconNameTakenException(\sprintf('The icon name "%s" belongs to another image.', $name));
        }

        $previousName = $this->nameOf($imageId);

        if ($previousName === $name) {
            return;
        }

        // Another answer may take the name between the check above and this
        // write: the storage refuses it with IconNameTakenException.
        $this->rows->name($imageId, $name);

        if (null !== $previousName) {
            $this->cache->forget($previousName);
        }

        $this->files = null;
        $this->cache->forget($name);
    }

    public function remove(int $imageId): void
    {
        $name = $this->nameOf($imageId);

        if (null === $name) {
            return;
        }

        $this->rows->removeImage($imageId);
        $this->files = null;
        $this->cache->forget($name);
    }
}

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

namespace OpenStudio\CmsBundle\Media\Icon;

/**
 * The storage of the names the images of the media library answer to as
 * icons: the rows of `cms_icon`, one name per image and one image per name.
 * Whether the image is still in the library is not its business (IconNames
 * asks the library). A write stamps the dates of the row from the clock of
 * the core (Storage\StoredTime).
 */
interface IconNameRows
{
    /**
     * Every name with its image, by name in alphabetical order.
     *
     * @return array<string, int> image id by name
     */
    public function all(): array;

    public function nameOf(int $imageId): ?string;

    /** The image that holds the name, null when none does. */
    public function holderOf(string $name): ?int;

    /**
     * Gives the name to the image: a new row when the image has none, its row
     * renamed otherwise.
     *
     * @throws IconNameTakenException when another image holds the name, even one that took it a moment before
     */
    public function name(int $imageId, string $name): void;

    /** Takes the name away from whichever image holds it. An unknown name is no error. */
    public function removeName(string $name): void;

    /** Takes its name away from the image. An image without one is no error. */
    public function removeImage(int $imageId): void;
}

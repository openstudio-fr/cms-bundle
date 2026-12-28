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

namespace OpenStudio\CmsBundle\ImportExport;

use OpenStudio\CmsBundle\Media\Library\MediaTexts;

/**
 * An image or a video a file names. All but the name is absent from a file written before the archives.
 */
final readonly class MediaEntry
{
    /**
     * @param int                       $id    the one it had on the site that exported
     * @param array<string, MediaTexts> $texts by locale
     */
    public function __construct(
        public int $id,
        public string $fileName,
        public ?string $path = null,
        public ?string $sha256 = null,
        public bool $decorative = false,
        public array $texts = [],
    ) {
    }
}

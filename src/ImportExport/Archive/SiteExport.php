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

namespace OpenStudio\CmsBundle\ImportExport\Archive;

/**
 * The document of a site, with the files that go with it.
 */
final readonly class SiteExport
{
    /**
     * @param array<string, mixed>  $document
     * @param array<string, string> $files    path on this server, by path in the archive
     */
    public function __construct(
        public array $document,
        public array $files,
    ) {
    }
}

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

use OpenStudio\CmsBundle\Settings\SiteIconSource;

/**
 * The icon source of a test: the name and the folder it is told.
 */
final class InMemorySiteIconSource implements SiteIconSource
{
    public function __construct(
        public ?string $fileName = null,
        public string $directory = '',
    ) {
    }

    public function fileName(): ?string
    {
        return $this->fileName;
    }

    public function directory(): string
    {
        return $this->directory;
    }
}

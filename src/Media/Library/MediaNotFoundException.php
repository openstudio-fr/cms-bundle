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

namespace OpenStudio\CmsBundle\Media\Library;

/**
 * A change asked of a record the media library does not hold.
 */
final class MediaNotFoundException extends \RuntimeException
{
    public function __construct(public readonly int $id)
    {
        parent::__construct(\sprintf('The media library holds no record %d.', $id));
    }
}

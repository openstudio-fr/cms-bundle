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

namespace OpenStudio\CmsBundle\Media\Admin;

/**
 * A file the media library does not take, with the reason an editor would be given.
 */
final class MediaRefusedException extends \RuntimeException
{
    public function __construct(
        public readonly MediaUploadRefusal $refusal,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($refusal->message(), 0, $previous);
    }
}

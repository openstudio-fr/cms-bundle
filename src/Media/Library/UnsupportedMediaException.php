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
 * A file the media library does not store: its type, read from its content,
 * is none it accepts, or it does not decode as the type it claims.
 */
final class UnsupportedMediaException extends \RuntimeException
{
}

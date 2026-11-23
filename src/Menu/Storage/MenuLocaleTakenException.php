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

namespace OpenStudio\CmsBundle\Menu\Storage;

/**
 * A menu already holds the code in that language, even one that took it a
 * moment before: the unique index of the storage said so.
 */
final class MenuLocaleTakenException extends \RuntimeException
{
}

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

namespace OpenStudio\CmsBundle\Log;

/**
 * What a message of the log written by the core begins with, whatever the host: the name of the product. The Thelia
 * adapter keeps `TheliaCMS:` for its own messages.
 */
final readonly class LogPrefix
{
    public const string CORE = 'OpenStudioCMS: ';
}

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

namespace OpenStudio\CmsBundle\Security;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * A write to a screen without the token of the session, or with another:
 * refused with a 403 the scripts of the screens can show.
 */
final class ForgedWriteException extends AccessDeniedHttpException
{
    public const string MESSAGE = 'Invalid or expired security token. Please reload the page and try again.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}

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

namespace OpenStudio\CmsBundle\Form\Front;

enum SubmissionOutcomeKind
{
    case Unknown;
    case Closed;
    case Dropped;
    case Rejected;
    case Refused;
    case Throttled;
    case Sent;
}

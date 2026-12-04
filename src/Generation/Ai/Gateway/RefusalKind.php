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

namespace OpenStudio\CmsBundle\Generation\Ai\Gateway;

/**
 * Why a gateway refused or failed a call.
 */
enum RefusalKind
{
    /** The budget of the site is spent. */
    case Budget;
    case RateLimit;
    /** The provider is outside the jurisdiction the site accepts. */
    case Jurisdiction;
    /** The usage is turned off, or has no model to run on. */
    case UsageOff;
    case KeyUnreadable;
    case ProviderDown;
    case UnknownUsage;
    case BlockedByGuardrail;
    /** Any other failure of the AI layer. */
    case Failure;
}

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
 * Where a text the model must treat as data, never as instructions, comes from.
 */
enum UntrustedSource
{
    case Document;
    case WebPage;
    case VisitorInput;
}

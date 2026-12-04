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
 * Why the model stopped writing. The value is what the usage ledger keeps in its stop reason.
 */
enum FinishReason: string
{
    case Completed = 'completed';
    case ToolCalls = 'tool_calls';
    case MaxTokens = 'max_tokens';
    case ContentFilter = 'content_filter';
    case Other = 'other';
}

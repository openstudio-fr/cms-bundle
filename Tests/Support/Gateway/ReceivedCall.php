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

namespace OpenStudio\CmsBundle\Tests\Support\Gateway;

/**
 * What reached the host for one call, in a view that names no type of it.
 */
final readonly class ReceivedCall
{
    /**
     * @param list<array{role: string, content: string, callId: ?string, toolCallIds: list<string>}> $messages
     * @param list<array{source: string, reference: string, content: string}>                        $untrusted
     * @param list<array{name: string, description: string, schema: array<string, mixed>}>           $tools
     */
    public function __construct(
        public string $usage,
        public ?string $system,
        public array $messages,
        public array $untrusted,
        public ?string $schemaName,
        public array $tools,
        public ?int $maxOutputTokens,
        public ?string $effort,
        public ?string $correlationId,
        public ?string $systemActor,
    ) {
    }
}

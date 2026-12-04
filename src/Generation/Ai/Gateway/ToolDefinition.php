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
 * A tool offered to the model.
 */
final readonly class ToolDefinition
{
    /**
     * @param array<string, mixed> $inputSchema JSON schema of the arguments
     */
    public function __construct(
        public string $name,
        public string $description,
        public array $inputSchema,
    ) {
    }
}

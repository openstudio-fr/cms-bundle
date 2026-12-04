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
 * The JSON schema the answer of the model is held to.
 */
final readonly class OutputSchema
{
    /**
     * @param array<string, mixed> $jsonSchema
     */
    public function __construct(
        public string $name,
        public array $jsonSchema,
    ) {
    }
}

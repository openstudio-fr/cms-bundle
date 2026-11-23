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

namespace OpenStudio\CmsBundle\Skill\Storage;

/**
 * What is written of a new skill, stored as given.
 */
final readonly class SkillValues
{
    public function __construct(
        public string $code,
        public string $name,
        public ?string $description,
        public ?string $body,
        public ?string $shippedBody,
        public string $origin,
        public int $position,
        public bool $enabled,
        public bool $always,
    ) {
    }
}

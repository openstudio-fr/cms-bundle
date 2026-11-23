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

namespace OpenStudio\CmsBundle\Form\Storage;

/**
 * The texts of a field in one language, as the table of translations holds them: a column written
 * as null reads as null. The choices are the string given, never decoded here.
 */
final readonly class FieldTexts
{
    public function __construct(
        public ?string $label = null,
        public ?string $placeholder = null,
        public ?string $help = null,
        public ?string $choices = null,
    ) {
    }
}

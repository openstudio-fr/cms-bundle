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
 * What an answer holds, written as given: the data is the JSON string the table keeps (never
 * decoded by the port), the address of the sender a keyed hash, the email as typed.
 */
final readonly class SubmissionValues
{
    public function __construct(
        public string $locale,
        public ?string $email,
        public ?string $data,
        public ?string $ipHash,
    ) {
    }
}

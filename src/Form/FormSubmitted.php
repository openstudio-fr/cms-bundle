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

namespace OpenStudio\CmsBundle\Form;

/**
 * A submission was kept: dispatched on a Symfony host (the application listens to it); on Thelia the webhook tells it.
 */
final readonly class FormSubmitted
{
    public function __construct(
        public string $formCode,
        public int $submissionId,
        public string $locale,
    ) {
    }
}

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
 * What a form holds apart from its texts, written as given: the recipients are the string the
 * table keeps, the page of the privacy policy an id nothing checks.
 */
final readonly class FormValues
{
    public function __construct(
        public string $code,
        public bool $active = true,
        public ?string $recipients = null,
        public bool $storeSubmissions = true,
        public int $retentionDays = 365,
        public bool $sendReceipt = false,
        public ?int $privacyPolicyPageId = null,
        public bool $leadEvent = true,
    ) {
    }
}

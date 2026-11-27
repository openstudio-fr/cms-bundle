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

namespace OpenStudio\CmsBundle\Form\Front;

use OpenStudio\CmsBundle\Form\FormDefinition;
use OpenStudio\CmsBundle\Form\ValidatedSubmission;

/**
 * What became of a submission, for the HTML post and for the JSON one to say each in their own way.
 */
final readonly class SubmissionOutcome
{
    private function __construct(
        public SubmissionOutcomeKind $kind,
        public ?FormDefinition $definition = null,
        public ?ValidatedSubmission $submission = null,
        public string $message = '',
        public int $waitingMinutes = 0,
        public bool $lead = false,
    ) {
    }

    public static function unknown(): self
    {
        return new self(SubmissionOutcomeKind::Unknown);
    }

    public static function closed(FormDefinition $definition, string $message): self
    {
        return new self(SubmissionOutcomeKind::Closed, $definition, message: $message);
    }

    /** Dropped as automated, and told what a person is told. */
    public static function dropped(FormDefinition $definition): self
    {
        return new self(SubmissionOutcomeKind::Dropped, $definition);
    }

    public static function rejected(FormDefinition $definition, ValidatedSubmission $submission): self
    {
        return new self(SubmissionOutcomeKind::Rejected, $definition, $submission);
    }

    public static function refused(FormDefinition $definition, string $message, ValidatedSubmission $submission): self
    {
        return new self(SubmissionOutcomeKind::Refused, $definition, $submission, $message);
    }

    public static function throttled(FormDefinition $definition, string $message, int $waitingMinutes): self
    {
        return new self(SubmissionOutcomeKind::Throttled, $definition, message: $message, waitingMinutes: $waitingMinutes);
    }

    public static function sent(FormDefinition $definition, bool $lead): self
    {
        return new self(SubmissionOutcomeKind::Sent, $definition, lead: $lead);
    }
}

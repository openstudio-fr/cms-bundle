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

namespace TheliaCMS\Form;

use OpenStudio\CmsBundle\Form\FormDefinition;
use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Form\Storage\SubmissionValues;
use OpenStudio\CmsBundle\Form\SubmissionData;
use OpenStudio\CmsBundle\Form\SubmissionRateLimiter;
use OpenStudio\CmsBundle\Form\ValidatedSubmission;
use OpenStudio\CmsBundle\Form\VisitorFingerprint;
use TheliaCMS\Webhook\SubmissionWebhook;

/**
 * What happens once a submission has been accepted: it is kept if the form says
 * so, it is sent on, and the person is answered.
 *
 * Storing and emailing are two settings rather than one behaviour: a site that
 * only wants the message in a mailbox should not be accumulating personal data
 * in a database it will forget to empty.
 */
final readonly class SubmissionStore
{
    public function __construct(
        private SubmissionMailer $mailer,
        private VisitorFingerprint $fingerprints,
        private SubmissionRateLimiter $rateLimiter,
        private SubmissionRows $submissions,
        private SubmissionWebhook $webhooks,
    ) {
    }

    public function keep(
        StoredForm $record,
        FormDefinition $definition,
        ValidatedSubmission $submission,
        string $locale,
        ?string $ipAddress,
    ): void {
        $now = new \DateTimeImmutable();

        $kept = null;

        if ($record->storeSubmissions) {
            $kept = $this->submissions->add($record->id, new SubmissionValues(
                $locale,
                $submission->email(),
                SubmissionData::encode($submission->answers, $now),
                $this->fingerprints->of($ipAddress),
            ));

            // Only a kept message is told: the webhook names it by its id,
            // and a message the form does not keep has none. The publisher
            // never throws, so a receiver that fails loses no message.
            $this->webhooks->submitted($kept);
        }

        $this->mailer->notifyRecipients($record, $definition, $submission->answers, $locale, $kept);

        $to = $submission->email();

        // Past the ceiling the copy is skipped without a word: the message is
        // kept and the recipients told, which is all the visitor asked for.
        if ($record->sendReceipt && null !== $to && $this->rateLimiter->allowsReceiptTo($to)) {
            $this->mailer->sendReceipt($record, $to, $locale);
        }
    }
}

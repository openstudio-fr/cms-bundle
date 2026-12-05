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

namespace OpenStudio\CmsBundle\Tests\Contract\Form;

use OpenStudio\CmsBundle\Form\AntiSpam;
use OpenStudio\CmsBundle\Form\FieldType;
use OpenStudio\CmsBundle\Form\Front\FormSubmission;
use OpenStudio\CmsBundle\Form\Front\SubmissionOutcome;
use OpenStudio\CmsBundle\Form\Front\SubmissionOutcomeKind;
use OpenStudio\CmsBundle\Form\Storage\FieldTexts;
use OpenStudio\CmsBundle\Form\Storage\FieldValues;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\FormTexts;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Form\SubmissionCheckEvent;
use OpenStudio\CmsBundle\Settings\SenderRateLimit;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The contract of the rule of a submission and of its store, written once and run on both hosts (Thelia: Propel ports,
 * its mailer and its webhook; Symfony: DBAL ports, the mailer component and the event): each outcome, what is kept and
 * not, the two mails, the receipt and its ceiling, the kept submission told, the stamp spent once, the rate limit, two
 * forms, two languages.
 *
 * The host gives the ports it holds (the rows of the forms, the service), what it kept, what was mailed and what was
 * told; a mail is read as `{from, fromName, to, replyTo, subject, html, text}`, what was told as `{form, id, locale}`.
 */
trait FormSubmissionContract
{
    private int $displays = 0;

    abstract protected function formRows(): FormRows;

    abstract protected function submission(): FormSubmission;

    abstract protected function antiSpam(): AntiSpam;

    abstract protected function events(): EventDispatcherInterface;

    /** Makes the visitor read the site in this language (`en_US` or `fr_FR`). */
    abstract protected function visitorReads(string $locale): void;

    /** The limit the host gives a sender. */
    abstract protected function senderLimit(): SenderRateLimit;

    /** The address the mails of the host go out from. */
    abstract protected function senderAddress(): string;

    /** The name the mails of the host go out under. */
    abstract protected function senderName(): string;

    /** Whether the mail may link to the screen of the answers (the host has the screen). */
    abstract protected function hostHasTheAnswersScreen(): bool;

    /**
     * @return list<array{email: ?string, locale: string, id: int, ipHash: ?string, data: string}>
     */
    abstract protected function keptBy(int $formId): array;

    /**
     * @return list<array{from: list<string>, fromName: string, to: list<string>, replyTo: list<string>, subject: string, html: string, text: string}>
     */
    abstract protected function mails(): array;

    /**
     * @return list<array{form: string, id: int, locale: string}>
     */
    abstract protected function told(): array;

    public function testAMessageIsKeptToldAndMailedToTheRecipients(): void
    {
        $form = $this->aForm('contract-a', recipients: 'sales@example.com,support@example.com');

        $outcome = $this->post('contract-a', [], '203.0.113.10');

        self::assertSame(SubmissionOutcomeKind::Sent, $outcome->kind);
        self::assertFalse($outcome->lead);
        self::assertSame('contract-a', $outcome->definition?->code);
        $kept = $this->keptBy($form);
        self::assertCount(1, $kept);
        self::assertSame('jeanne@example.com', $kept[0]['email']);
        self::assertSame('en_US', $kept[0]['locale']);
        self::assertStringContainsString('I would like a quote', $kept[0]['data']);
        self::assertStringNotContainsString('203.0.113.10', $kept[0]['data']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $kept[0]['ipHash'], 'The sender is kept as a hash.');
        self::assertSame([['form' => 'contract-a', 'id' => $kept[0]['id'], 'locale' => 'en_US']], $this->told());

        $mails = $this->mails();
        self::assertCount(1, $mails);
        self::assertSame([$this->senderAddress()], $mails[0]['from']);
        self::assertSame($this->senderName(), $mails[0]['fromName']);
        self::assertSame(['sales@example.com', 'support@example.com'], $mails[0]['to']);
        self::assertSame(['jeanne@example.com'], $mails[0]['replyTo']);
        self::assertSame('New message from the site: Contact', $mails[0]['subject']);
        self::assertStringContainsString('I would like a quote', $mails[0]['text']);
        self::assertStringContainsString('I would like a quote', $mails[0]['html']);
        self::assertStringContainsString('Someone filled in the "Contact" form.', $mails[0]['text']);
    }

    public function testTheMailLinksToTheAnswerOnlyWhereTheHostHasTheScreen(): void
    {
        $form = $this->aForm('contract-link', recipients: 'sales@example.com');

        $this->post('contract-link', [], '203.0.113.11');

        $mail = $this->mails()[0];
        $marker = '#cms-submission-'.$this->keptBy($form)[0]['id'];

        if ($this->hostHasTheAnswersScreen()) {
            self::assertStringContainsString($marker, $mail['text']);
            self::assertStringContainsString($marker, $mail['html']);
            self::assertStringContainsString('Open this answer in the back office', $mail['text']);
        } else {
            self::assertStringNotContainsString('#cms-submission-', $mail['text']);
            self::assertStringNotContainsString('#cms-submission-', $mail['html']);
            self::assertStringNotContainsString('Open this answer', $mail['text']);
        }
    }

    public function testAFormThatKeepsNothingTellsNothingButStillMailsTheRecipients(): void
    {
        $form = $this->aForm('contract-nokeep', recipients: 'sales@example.com', storeSubmissions: false);

        $outcome = $this->post('contract-nokeep', [], '203.0.113.12');

        self::assertSame(SubmissionOutcomeKind::Sent, $outcome->kind);
        self::assertSame([], $this->keptBy($form));
        self::assertSame([], $this->told());
        self::assertCount(1, $this->mails());
        self::assertStringNotContainsString('#cms-submission-', $this->mails()[0]['text']);
    }

    public function testAFormWithNoRecipientMailsNobody(): void
    {
        $this->aForm('contract-norecipient', recipients: '');

        $this->post('contract-norecipient', [], '203.0.113.13');

        self::assertSame([], $this->mails());
    }

    public function testAFormWithNoEmailFieldHasNoReplyToAndNoCopy(): void
    {
        $form = $this->aForm('contract-noemail', recipients: 'sales@example.com', sendReceipt: true, emailField: false);

        $outcome = $this->post('contract-noemail', [], '203.0.113.16');

        self::assertSame(SubmissionOutcomeKind::Sent, $outcome->kind);
        self::assertNull($this->keptBy($form)[0]['email']);
        $mails = $this->mails();
        self::assertCount(1, $mails, 'The recipients are told, nobody is sent a copy.');
        self::assertSame(['sales@example.com'], $mails[0]['to']);
        self::assertSame([], $mails[0]['replyTo']);
    }

    public function testTheAnswersAreEscapedInTheHtmlMailAndTickBoxesReadYesOrNo(): void
    {
        $this->aForm('contract-escape', recipients: 'sales@example.com', consentField: true, messageLabel: 'Message <b>&</b>');

        $this->post('contract-escape', ['message' => '<script>alert("x")</script>', 'contact_me' => '1'], '203.0.113.17');
        $this->post('contract-escape', [], '203.0.113.18');

        $mails = $this->mails();
        self::assertCount(2, $mails);
        self::assertStringNotContainsString('<script>', $mails[0]['html']);
        self::assertStringContainsString('&lt;script&gt;', $mails[0]['html']);
        self::assertStringContainsString('<script>alert("x")</script>', $mails[0]['text']);
        self::assertStringContainsString('You may contact me: Yes', $mails[0]['text']);
        self::assertStringContainsString('You may contact me: No', $mails[1]['text']);
        self::assertStringContainsString('<th scope="row" style="text-align:left;padding:4px 12px 4px 0;vertical-align:top">You may contact me</th>', $mails[0]['html']);
        self::assertStringContainsString('Message &lt;b&gt;&amp;&lt;/b&gt;</th>', $mails[0]['html']);
        self::assertStringContainsString('Message <b>&</b>: <script>', $mails[0]['text']);
    }

    public function testTheCopyGoesToThePersonOnlyWhenAskedWithTheTextOfTheSiteAndNoneOfTheAnswers(): void
    {
        $this->aForm('contract-receipt', recipients: 'sales@example.com', sendReceipt: true, receiptSubject: 'Got it', receiptBody: 'We answer <within> two days & more.');
        $this->aForm('contract-noreceipt', recipients: 'sales@example.com', sendReceipt: false);

        $this->post('contract-noreceipt', [], '203.0.113.14');
        self::assertCount(1, $this->mails(), 'No copy when the form does not ask for one.');

        $this->post('contract-receipt', [], '203.0.113.14');
        $mails = $this->mails();

        self::assertCount(3, $mails);
        $receipt = $mails[2];
        self::assertSame([$this->senderAddress()], $receipt['from']);
        self::assertSame(['jeanne@example.com'], $receipt['to']);
        self::assertSame([], $receipt['replyTo']);
        self::assertSame('Got it', $receipt['subject']);
        self::assertSame('We answer <within> two days & more.', $receipt['text']);
        self::assertStringContainsString('We answer &lt;within&gt; two days &amp; more.', $receipt['html']);
        self::assertStringNotContainsString('I would like a quote', $receipt['text'].$receipt['html']);
        self::assertSame(['sales@example.com'], $mails[1]['to']);
    }

    public function testWithNoTextOfItsOwnTheCopyOnlySaysTheMessageArrived(): void
    {
        $this->aForm('contract-plain', recipients: '', sendReceipt: true);

        $this->post('contract-plain', [], '203.0.113.15');

        $mails = $this->mails();
        self::assertCount(1, $mails);
        self::assertSame('We have received your message', $mails[0]['subject']);
        self::assertSame('Thank you for writing to us. We have received your message.', $mails[0]['text']);
    }

    public function testAnAddressReceivesThreeCopiesADayWhoeverSendsThemAndTheMessagesAreKeptAnyway(): void
    {
        $form = $this->aForm('contract-ceiling', recipients: 'sales@example.com', sendReceipt: true);

        for ($sender = 1; $sender <= 5; ++$sender) {
            $outcome = $this->post('contract-ceiling', ['email' => 'Victim@Example.com'], '203.0.113.'.(20 + $sender));
            self::assertSame(SubmissionOutcomeKind::Sent, $outcome->kind);
        }

        $copies = array_filter($this->mails(), static fn (array $mail): bool => ['victim@example.com'] === array_map('strtolower', $mail['to']));
        $recipients = array_filter($this->mails(), static fn (array $mail): bool => ['sales@example.com'] === $mail['to']);

        self::assertCount(3, $copies);
        self::assertCount(5, $recipients);
        self::assertCount(5, $this->keptBy($form));
        self::assertCount(5, array_unique(array_column($this->keptBy($form), 'ipHash')), 'Each sender has a hash of their own.');
    }

    public function testTheTrapAndAForgedOrTooFreshStampAreToldSentAndKeepNothing(): void
    {
        $form = $this->aForm('contract-robot', recipients: 'sales@example.com');
        $listened = $this->listenToChecks(static fn (SubmissionCheckEvent $event) => null);

        $trapped = $this->post('contract-robot', [AntiSpam::TRAP_FIELD => 'https://spam.example'], '203.0.113.30');
        $forged = $this->post('contract-robot', [AntiSpam::STAMP_FIELD => time().'.forged'], '203.0.113.30');
        $missing = $this->post('contract-robot', [AntiSpam::STAMP_FIELD => null], '203.0.113.30');
        $tooFresh = $this->post('contract-robot', [AntiSpam::STAMP_FIELD => $this->antiSpam()->stamp('contract-robot', new \DateTimeImmutable())], '203.0.113.30');
        $stoppedListening = $this->stopListening($listened);

        foreach ([$trapped, $forged, $missing, $tooFresh] as $outcome) {
            self::assertSame(SubmissionOutcomeKind::Dropped, $outcome->kind);
            self::assertSame('contract-robot', $outcome->definition?->code);
        }

        self::assertSame([], $this->keptBy($form));
        self::assertSame([], $this->mails());
        self::assertSame([], $this->told());
        self::assertSame(0, $stoppedListening, 'A robot is not worth the check of another module.');
    }

    public function testAStampCarriesOneMessageAndAReplayIsDropped(): void
    {
        $form = $this->aForm('contract-replay', recipients: 'sales@example.com');
        $answers = $this->answers('contract-replay');

        $first = $this->post('contract-replay', $answers, '203.0.113.31');
        $again = $this->post('contract-replay', $answers, '203.0.113.31');
        $elsewhere = $this->post('contract-replay', $answers, '203.0.113.32');

        self::assertSame(SubmissionOutcomeKind::Sent, $first->kind);
        self::assertSame(SubmissionOutcomeKind::Dropped, $again->kind);
        self::assertSame(SubmissionOutcomeKind::Dropped, $elsewhere->kind);
        self::assertCount(1, $this->keptBy($form));
        self::assertCount(1, $this->mails());
        self::assertCount(1, $this->told());
    }

    public function testAFieldFilledInWronglyIsSentBackWithItsErrorAndWhatWasTypedAndTheStampIsNotSpent(): void
    {
        $form = $this->aForm('contract-invalid', recipients: 'sales@example.com');
        $listened = $this->listenToChecks(static fn (SubmissionCheckEvent $event) => null);
        $answers = $this->answers('contract-invalid');

        $rejected = $this->post('contract-invalid', [...$answers, 'email' => 'not-an-address', 'name' => ''], '203.0.113.33');
        $asked = $this->stopListening($listened);

        self::assertSame(SubmissionOutcomeKind::Rejected, $rejected->kind);
        $submission = $rejected->submission;
        self::assertNotNull($submission);
        self::assertSame(['name', 'email'], array_keys($submission->errors));
        self::assertSame('not-an-address', $submission->entered['email']);
        self::assertSame('', $submission->entered['name']);
        self::assertSame([], $this->keptBy($form));
        self::assertSame(0, $asked, 'The check of another module is asked about a message worth keeping only.');

        $corrected = $this->post('contract-invalid', $answers, '203.0.113.33');
        self::assertSame(SubmissionOutcomeKind::Sent, $corrected->kind, 'The same stamp goes through once the field is right.');
        self::assertCount(1, $this->keptBy($form));
    }

    public function testAModuleCheckRefusesAMessageWorthKeepingKeepsWhatWasTypedAndLeavesTheStamp(): void
    {
        $form = $this->aForm('contract-check', recipients: 'sales@example.com');
        $answers = $this->answers('contract-check');
        $seen = [];
        $refuse = $this->listenToChecks(static function (SubmissionCheckEvent $event) use (&$seen): void {
            $seen[] = [$event->formCode, $event->request->getClientIp()];
            $event->refuse('Try again in a moment.');
        });

        $refused = $this->post('contract-check', $answers, '203.0.113.34');
        $this->stopListening($refuse);

        self::assertSame(SubmissionOutcomeKind::Refused, $refused->kind);
        self::assertSame('Try again in a moment.', $refused->message);
        self::assertSame('jeanne@example.com', $refused->submission?->entered['email']);
        self::assertSame([['contract-check', '203.0.113.34']], $seen);
        self::assertSame([], $this->keptBy($form));
        self::assertSame([], $this->mails());
        self::assertSame([], $this->told());

        self::assertSame(SubmissionOutcomeKind::Sent, $this->post('contract-check', $answers, '203.0.113.34')->kind, 'A refused message does not spend its stamp.');
    }

    public function testAClosedFormRefusesAndAnUnknownOneIsNotFound(): void
    {
        $form = $this->aForm('contract-closed', recipients: 'sales@example.com', active: false);

        $closed = $this->post('contract-closed', [], '203.0.113.35');
        $unknown = $this->post('contract-nothing-here', [], '203.0.113.35');

        self::assertSame(SubmissionOutcomeKind::Closed, $closed->kind);
        self::assertSame('This form is closed and no longer accepts messages.', $closed->message);
        self::assertSame('contract-closed', $closed->definition?->code);
        self::assertSame(SubmissionOutcomeKind::Unknown, $unknown->kind);
        self::assertNull($unknown->definition);
        self::assertSame([], $this->keptBy($form));
        self::assertSame([], $this->mails());
    }

    public function testTheSenderOverTheLimitIsToldHowLongToWaitAndOnlyForThatFormAndThatSender(): void
    {
        $limit = $this->senderLimit();
        $form = $this->aForm('contract-limit', recipients: '');
        $other = $this->aForm('contract-limit-other', recipients: '');

        for ($sent = 1; $sent <= $limit->attempts; ++$sent) {
            self::assertSame(SubmissionOutcomeKind::Sent, $this->post('contract-limit', [], '203.0.113.40')->kind, \sprintf('Message %d was refused.', $sent));
        }

        // A message that is wrong or automated does not count against the sender: only what would be kept does.
        self::assertSame(SubmissionOutcomeKind::Rejected, $this->post('contract-limit', ['email' => 'nope'], '203.0.113.40')->kind);
        $over = $this->post('contract-limit', [], '203.0.113.40');

        self::assertSame(SubmissionOutcomeKind::Throttled, $over->kind);
        self::assertSame($limit->minutes, $over->waitingMinutes);
        self::assertSame(\sprintf('Too many messages have been sent from here. Try again in %d minutes.', $limit->minutes), $over->message);
        self::assertSame(SubmissionOutcomeKind::Sent, $this->post('contract-limit', [], '203.0.113.41')->kind, 'Another sender is not held back.');
        self::assertSame(SubmissionOutcomeKind::Sent, $this->post('contract-limit-other', [], '203.0.113.40')->kind, 'Another form is not held back.');
        self::assertCount($limit->attempts + 1, $this->keptBy($form));
        self::assertCount(1, $this->keptBy($other));
    }

    public function testALeadIsReportedOnlyWhenTheFormReportsOneAndTheAgreementWasGiven(): void
    {
        $this->aForm('contract-lead', recipients: '', leadEvent: true, consentField: true);
        $this->aForm('contract-nolead', recipients: '', leadEvent: false, consentField: true);

        $agreed = $this->post('contract-lead', ['contact_me' => '1'], '203.0.113.50');
        $declined = $this->post('contract-lead', [], '203.0.113.50');
        $notReported = $this->post('contract-nolead', ['contact_me' => '1'], '203.0.113.50');

        self::assertTrue($agreed->lead);
        self::assertFalse($declined->lead);
        self::assertFalse($notReported->lead);
    }

    public function testAVisitorWhoReadsTheSiteInFrenchIsAnsweredAndMailedInFrench(): void
    {
        $form = $this->aForm('contract-fr', recipients: 'sales@example.com', sendReceipt: true, consentField: true, receiptSubject: 'Got it', receiptBody: 'We answer within two days.', frenchReceiptSubject: 'Bien reçu', frenchReceiptBody: 'Nous répondons sous deux jours.');
        $this->aForm('contract-fr-closed', recipients: '', active: false);
        $english = $this->post('contract-fr', [], '203.0.113.60');

        $this->visitorReads('fr_FR');
        $french = $this->post('contract-fr', ['contact_me' => '1'], '203.0.113.61');

        self::assertSame(SubmissionOutcomeKind::Sent, $english->kind);
        self::assertSame(SubmissionOutcomeKind::Sent, $french->kind);
        self::assertSame(['en_US', 'fr_FR'], array_column($this->keptBy($form), 'locale'));

        $mails = $this->mails();
        self::assertCount(4, $mails);
        self::assertSame('New message from the site: Contact', $mails[0]['subject']);
        self::assertSame('Got it', $mails[1]['subject']);
        self::assertSame('We answer within two days.', $mails[1]['text']);
        self::assertSame('Nouveau message depuis le site : Contactez-nous', $mails[2]['subject']);
        self::assertStringContainsString('Vous pouvez me contacter: Oui', $mails[2]['text']);
        self::assertSame('Bien reçu', $mails[3]['subject']);
        self::assertStringContainsString('Quelqu’un a rempli le formulaire « Contactez-nous ».', $mails[2]['text']);
        self::assertSame('Nous répondons sous deux jours.', $mails[3]['text']);
        self::assertSame('fr_FR', $this->told()[1]['locale']);

        $closedInFrench = $this->post('contract-fr-closed', [], '203.0.113.62');
        self::assertSame('Ce formulaire est fermé et n’accepte plus de messages.', $closedInFrench->message);
    }

    /**
     * Makes a form with a name, an email and a message field (and an agreement, when asked), the texts in both languages.
     */
    private function aForm(
        string $code,
        string $recipients,
        bool $active = true,
        bool $storeSubmissions = true,
        bool $sendReceipt = false,
        string $receiptSubject = '',
        string $receiptBody = '',
        string $frenchReceiptBody = '',
        bool $leadEvent = false,
        bool $consentField = false,
        bool $emailField = true,
        string $messageLabel = 'Message',
        string $frenchReceiptSubject = '',
    ): int {
        $rows = $this->formRows();
        $id = $rows->addForm(
            new FormValues($code, $active, $recipients, $storeSubmissions, 365, $sendReceipt, null, $leadEvent),
            [
                'en_US' => new FormTexts(title: 'Contact', receiptSubject: $receiptSubject, receiptBody: $receiptBody),
                'fr_FR' => new FormTexts(title: 'Contactez-nous', receiptSubject: $frenchReceiptSubject, receiptBody: $frenchReceiptBody),
            ],
        );

        $fields = [['text', 'name', true, 'Name', 'Nom'], ['email', 'email', true, 'Email', 'Courriel'], ['textarea', 'message', true, $messageLabel, 'Message']];

        if (!$emailField) {
            unset($fields[1]);
        }

        if ($consentField) {
            $fields[] = [FieldType::Consent->value, 'contact_me', false, 'You may contact me', 'Vous pouvez me contacter'];
        }

        foreach (array_values($fields) as $position => [$type, $name, $required, $english, $french]) {
            $rows->addField($id, $position, new FieldValues($type, $name, $required), ['en_US' => new FieldTexts(label: $english), 'fr_FR' => new FieldTexts(label: $french)]);
        }

        return $id;
    }

    /**
     * What a visitor sends to the form `$code`: the stamp is the one that form issued, a second further back for each display.
     *
     * @return array<string, string>
     */
    private function answers(string $code): array
    {
        ++$this->displays;

        return [
            'name' => 'Jeanne',
            'email' => 'jeanne@example.com',
            'message' => 'I would like a quote',
            AntiSpam::TRAP_FIELD => '',
            AntiSpam::STAMP_FIELD => $this->antiSpam()->stamp($code, new \DateTimeImmutable('-'.(10 + $this->displays).' seconds')),
        ];
    }

    /**
     * Posts what `answers()` gives with the fields given set over it (a null removes one), as a visitor at this address.
     *
     * @param array<string, string|null> $given
     */
    private function post(string $code, array $given, string $ipAddress): SubmissionOutcome
    {
        $input = array_filter([...$this->answers($code), ...$given], static fn (?string $value): bool => null !== $value);
        $request = Request::create('/cms-form/'.$code, 'POST', $input, server: ['REMOTE_ADDR' => $ipAddress, 'HTTP_REFERER' => 'http://localhost/contact']);

        return $this->submission()->submit($request, $code, $input);
    }

    /**
     * @param callable(SubmissionCheckEvent): mixed $listener
     */
    private function listenToChecks(callable $listener): \stdClass
    {
        $handle = new \stdClass();
        $handle->asked = 0;
        $handle->listener = static function (SubmissionCheckEvent $event) use ($listener, $handle): void {
            ++$handle->asked;
            $listener($event);
        };
        $this->events()->addListener(SubmissionCheckEvent::class, $handle->listener);

        return $handle;
    }

    /** Stops listening and says how many times the listener was asked. */
    private function stopListening(\stdClass $handle): int
    {
        $this->events()->removeListener(SubmissionCheckEvent::class, $handle->listener);

        return $handle->asked;
    }
}

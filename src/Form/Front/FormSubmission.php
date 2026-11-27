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

use OpenStudio\CmsBundle\Form\AntiSpam;
use OpenStudio\CmsBundle\Form\FormCatalog;
use OpenStudio\CmsBundle\Form\SubmissionCheckEvent;
use OpenStudio\CmsBundle\Form\SubmissionRateLimiter;
use OpenStudio\CmsBundle\Form\SubmissionStore;
use OpenStudio\CmsBundle\Form\SubmissionValidator;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The one rule for what a visitor sent to a form, whichever way it came (the HTML post, the JSON one): the checks a
 * robot meets, the validation, the check of another module, the rate limit, the stamp spent, the keeping. It answers
 * with an outcome; saying it (a flash and a redirect, a JSON) is the business of the caller.
 *
 * There is no CSRF token here, and that is deliberate: the form is public, so the token would be handed to anyone who
 * asks for the page, and it would protect nothing. What actually has to hold is that the submission is not automated
 * and not replayed, which is what the trap field, the signed stamp spent by the message it carried and the rate limit
 * are for.
 */
final readonly class FormSubmission
{
    public function __construct(
        private FormCatalog $forms,
        private SubmissionValidator $validator,
        private SubmissionStore $store,
        private SubmissionRateLimiter $rateLimiter,
        private AntiSpam $antiSpam,
        private Languages $languages,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
        private EventDispatcherInterface $events,
    ) {
    }

    /**
     * @param array<array-key, mixed> $input what was sent, field name to value, with the trap and the stamp
     */
    public function submit(Request $request, string $code, array $input): SubmissionOutcome
    {
        $record = $this->forms->record($code);

        if (null === $record) {
            return SubmissionOutcome::unknown();
        }

        $locale = $this->languages->visitor()->locale;
        $definition = $this->forms->definitionOf($record, $locale);

        if (!$record->active) {
            return SubmissionOutcome::closed($definition, $this->trans('This form is closed and no longer accepts messages.', [], $locale));
        }

        // Silence, on purpose: a robot that filled the trap or posted a stamp
        // this site never issued is told the same thing as everybody else. An
        // error message is feedback, and feedback is what a robot tunes against.
        if (!$this->antiSpam->trapIsUntouched($input) || !$this->antiSpam->stampIsPlausible($code, $input)) {
            $this->logger->info('Thelia CMS: a submission of the "{form}" form was dropped as automated.', ['form' => $code]);

            return SubmissionOutcome::dropped($definition);
        }

        $submission = $this->validator->validate($definition->fields, $input);

        if (!$submission->isValid()) {
            return SubmissionOutcome::rejected($definition, $submission);
        }

        // What another module checks, a captcha for one: asked only once the
        // message is worth keeping, so a token is spent on nothing else, and
        // before it counts against the rate limit. Refused, it keeps what was
        // typed, as a mistyped field does.
        $check = $this->events->dispatch(new SubmissionCheckEvent($code, $request));

        if (null !== $check->refusal()) {
            return SubmissionOutcome::refused($definition, $check->refusal(), $submission);
        }

        // Counted here rather than before the checks above: what has to be
        // capped is the messages that get stored and emailed, not the attempts.
        // Someone mistyping their address six times on a long form would
        // otherwise be locked out for an hour for filling the form in badly.
        if (!$this->rateLimiter->allows($code, $request->getClientIp())) {
            $minutes = $this->rateLimiter->waitingMinutes();

            return SubmissionOutcome::throttled($definition, $this->trans(
                'Too many messages have been sent from here. Try again in %minutes% minutes.',
                ['%minutes%' => $minutes],
                $locale,
            ), $minutes);
        }

        // Spent here, once the message is about to be kept: a message sent back
        // for a mistyped field goes again with the stamp of the same display.
        // A stamp that already carried a message is a replay, told what a robot
        // is told.
        if (!$this->rateLimiter->spendsStamp($code, (string) AntiSpam::stampOf($input))) {
            $this->logger->info('Thelia CMS: a submission of the "{form}" form was dropped, its stamp had already carried a message.', ['form' => $code]);

            return SubmissionOutcome::dropped($definition);
        }

        $this->store->keep($record, $definition, $submission, $locale, $request->getClientIp());

        // A conversion is reported only when the form is set to report one and
        // the person agreed to be contacted: measuring a lead the site is not
        // allowed to act on is measuring nothing, and doing it without the
        // agreement is processing the visit for a purpose they refused.
        return SubmissionOutcome::sent($definition, $record->leadEvent && $submission->consentGranted());
    }

    /**
     * @param array<string, string|int> $parameters
     */
    private function trans(string $message, array $parameters, string $locale): string
    {
        // In the language of the visitor, whichever language the translator of the application happens to hold.
        return $this->translator->trans($message, $parameters, TranslationDomain::NAME, $locale);
    }
}

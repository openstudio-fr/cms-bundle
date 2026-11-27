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
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Receives what a visitor sent and takes them back to the page they were on.
 *
 * Answering with a redirect rather than with a page is what keeps a reload from
 * sending the same message twice: the outcome travels in the session and the
 * page renders it on the way back. The rule of a submission is `FormSubmission`'s.
 */
final readonly class CmsFormSubmitController
{
    public function __construct(
        private FormSubmission $submission,
        private SubmissionFlash $flash,
    ) {
    }

    #[Route('/cms-form/{code}', name: 'cms.form.submit', requirements: ['code' => '[a-z0-9-]+'], methods: ['POST'])]
    public function __invoke(Request $request, string $code): Response
    {
        $outcome = $this->submission->submit($request, $code, $request->request->all());
        $definition = $outcome->definition ?? throw new NotFoundHttpException();

        match ($outcome->kind) {
            SubmissionOutcomeKind::Closed, SubmissionOutcomeKind::Throttled => $this->flash->refused($code, $outcome->message),
            SubmissionOutcomeKind::Refused => $this->flash->refused($code, $outcome->message, $outcome->submission->entered ?? []),
            SubmissionOutcomeKind::Rejected => $this->flash->rejected($code, $outcome->submission ?? throw new \LogicException('A rejection carries its submission.')),
            SubmissionOutcomeKind::Dropped => $this->flash->sent($code),
            SubmissionOutcomeKind::Sent => $this->flash->sent($code, $outcome->lead),
            SubmissionOutcomeKind::Unknown => throw new \LogicException('An unknown form has no definition.'),
        };

        return $this->backTo($request, $definition);
    }

    /**
     * Back to the page the form was posted from, at the form itself.
     *
     * The address comes from the request headers, so it is checked against the
     * host being served: a redirect built from what the caller sent is an open
     * redirect, and one on a contact form is a phishing tool.
     */
    private function backTo(Request $request, FormDefinition $definition): RedirectResponse
    {
        $path = ReturnPath::of((string) $request->headers->get('referer'), $request->getHost());

        return new RedirectResponse($path.'#'.$definition->anchor());
    }
}

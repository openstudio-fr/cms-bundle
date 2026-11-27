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

namespace OpenStudio\CmsBundle\Symfony\ReadApi;

use OpenStudio\CmsBundle\Form\Front\FormSubmission;
use OpenStudio\CmsBundle\Form\Front\SubmissionOutcome;
use OpenStudio\CmsBundle\Form\Front\SubmissionOutcomeKind;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * A form posted as JSON: `POST /api/cms/forms/{code}`, a body that is an object of field names to values (or a
 * form-encoded body), with the trap and stamp fields the HTML form carries (the stamp comes from the form a client
 * read). The rule is `FormSubmission`'s, the same as the HTML post; a robot is told what a person is told. No route
 * attribute: `SymfonyRoutes` declares it. Never filed under a cache tag, and told so (`Cache-Control: no-store`).
 */
#[AsController]
final readonly class FormApiController
{
    public function __construct(
        private FormSubmission $submission,
    ) {
    }

    public function __invoke(Request $request, string $code): JsonResponse
    {
        $input = $this->input($request);

        if (null === $input) {
            return $this->answer($request, ['status' => 400], 400);
        }

        $outcome = $this->submission->submit($request, $code, $input);

        return match ($outcome->kind) {
            SubmissionOutcomeKind::Unknown => $this->answer($request, ['status' => 404], 404),
            SubmissionOutcomeKind::Closed => $this->answer($request, ['status' => 'closed', 'message' => $outcome->message], 410),
            SubmissionOutcomeKind::Throttled => $this->answer(
                $request,
                ['status' => 'throttled', 'message' => $outcome->message],
                429,
                ['Retry-After' => (string) ($outcome->waitingMinutes * 60)],
            ),
            SubmissionOutcomeKind::Rejected => $this->answer($request, [
                'status' => 'rejected',
                'errors' => $this->errors($outcome),
                'entered' => (object) ($outcome->submission->entered ?? []),
            ], 422),
            SubmissionOutcomeKind::Refused => $this->answer($request, [
                'status' => 'refused',
                'message' => $outcome->message,
                'entered' => (object) ($outcome->submission->entered ?? []),
            ], 422),
            SubmissionOutcomeKind::Dropped => $this->answer($request, ['status' => 'sent', 'lead' => false], 201),
            SubmissionOutcomeKind::Sent => $this->answer($request, ['status' => 'sent', 'lead' => $outcome->lead], 201),
        };
    }

    /**
     * @return array<string, mixed>|null null when the body is not an object
     */
    private function input(Request $request): ?array
    {
        if ('json' !== $request->getContentTypeFormat()) {
            return $request->request->all();
        }

        $object = json_decode($request->getContent());

        if (!$object instanceof \stdClass) {
            return null;
        }

        $input = json_decode($request->getContent(), true);

        return \is_array($input) ? $input : null;
    }

    /**
     * @return array<string, list<string>>
     */
    private function errors(SubmissionOutcome $outcome): array
    {
        $errors = [];

        foreach ($outcome->submission->errors ?? [] as $field => $message) {
            $errors[(string) $field] = [$message];
        }

        return $errors;
    }

    /**
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     */
    private function answer(Request $request, array $payload, int $status, array $headers = []): JsonResponse
    {
        $response = ApiResponse::json($request, $payload, $status);
        $response->headers->set('Cache-Control', 'no-store');

        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }
}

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

namespace OpenStudio\CmsBundle\Generation\Text\Admin;

use OpenStudio\CmsBundle\Generation\Admin\CostWording;
use OpenStudio\CmsBundle\Generation\Admin\DetachedSession;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationException;
use OpenStudio\CmsBundle\Generation\GenerationRefusedException;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\GenerationUnavailableException;
use OpenStudio\CmsBundle\Generation\InvalidGenerationException;
use OpenStudio\CmsBundle\Generation\Text\TextField;
use OpenStudio\CmsBundle\Generation\Text\TextGenerator;
use OpenStudio\CmsBundle\Generation\Text\TextOutcomes;
use OpenStudio\CmsBundle\Generation\Text\TextRequest;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Locale\ShopLanguages;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Writes the text of one rich-text field from a brief, for the script beside
 * the field: the text comes back as JSON and nothing is saved but the row of
 * the ledger. The field holds it once the editor chose to put it there, and
 * the form saves it as if they had typed it.
 *
 * A call carries an id the screen made: what it answered is kept under it a
 * few minutes, and `outcome` gives it back when the connection was cut before
 * the answer arrived, rather than having the text written and billed twice.
 *
 * Served on a Symfony host only where it has the AI (`SymfonyRoutes`), where the button sits beside the summary and
 * the description of a page (`TextBriefScripts`).
 */
#[Route('/admin/cms/text', name: 'admin.cms.text.')]
final readonly class TextBriefController
{
    /** The objects whose fields the button sits beside. */
    public const array TYPES = ['page', 'product', 'category', 'brand', 'folder', 'content'];

    private const int BRIEF_LENGTH = 20000;

    private const int CURRENT_LENGTH = 100000;

    public function __construct(
        private TextGenerator $generator,
        private AdministratorAccess $access,
        private AdminControllerSupport $support,
        private ShopLanguages $languages,
        private TextOutcomes $outcomes,
        private CostWording $costs,
    ) {
    }

    #[Route('/generate', name: 'generate', methods: ['POST'])]
    public function generate(Request $request): JsonResponse
    {
        $this->denyUnlessMayGenerate();

        // The text is written to the end and kept even when the browser stops
        // waiting: it was asked for, and it is billed.
        ignore_user_abort(true);
        set_time_limit(0);

        [$status, $answer] = $this->answer($request);
        $this->outcomes->keep($this->adminId(), (string) $request->request->get('request', ''), $status, $answer);

        return new JsonResponse($answer, $status);
    }

    /**
     * What a call answered, read back by the id the screen gave it: 404 while
     * the text is still being written, or when nothing is kept under that id.
     */
    #[Route('/outcome', name: 'outcome', methods: ['POST'])]
    public function outcome(Request $request): JsonResponse
    {
        $this->denyUnlessMayGenerate();

        $outcome = $this->outcomes->find($this->adminId(), (string) $request->request->get('request', ''));

        if (null === $outcome) {
            return new JsonResponse(['pending' => true], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse($outcome['answer'], $outcome['status']);
    }

    /**
     * @return array{0: int, 1: array<string, string>}
     */
    private function answer(Request $request): array
    {
        $type = (string) $request->request->get('type', '');
        $field = TextField::tryFrom((string) $request->request->get('field', ''));
        $locale = (string) $request->request->get('locale', '');
        $brief = trim((string) $request->request->get('brief', ''));
        $current = (string) $request->request->get('current', '');

        if (!\in_array($type, self::TYPES, true) || !$field instanceof TextField || !$this->languages->isActive($locale)) {
            return [Response::HTTP_BAD_REQUEST, ['error' => $this->support->translate('This field cannot be written from a brief.')]];
        }

        if ('' === $brief) {
            return [Response::HTTP_UNPROCESSABLE_ENTITY, ['error' => $this->support->translate('Say in the brief what the text should say.')]];
        }

        if (mb_strlen($brief) > self::BRIEF_LENGTH || \strlen($current) > self::CURRENT_LENGTH) {
            return [Response::HTTP_UNPROCESSABLE_ENTITY, ['error' => $this->support->translate('The brief or the text of the field is too long.')]];
        }

        // A form whose object has no id yet posts the field empty, which `getInt()` refuses as a bad request.
        $id = '' === $request->request->getString('id') ? 0 : $request->request->getInt('id');
        $target = GenerationTarget::field($type, max(0, $id), (string) $request->request->get('title', ''), $locale);
        $generation = GenerationRequest::text($target, $locale, new Brief(
            $brief,
            self::optional($request->request->get('tone')),
            self::optional($request->request->get('audience')),
        ));

        try {
            $result = DetachedSession::run($request, fn () => $this->generator->generate(new TextRequest($generation, $field, $current)));
        } catch (GenerationUnavailableException $exception) {
            return [Response::HTTP_SERVICE_UNAVAILABLE, ['error' => $exception->getMessage()]];
        } catch (GenerationRefusedException|InvalidGenerationException $exception) {
            return [Response::HTTP_UNPROCESSABLE_ENTITY, ['error' => $exception->getMessage()]];
        } catch (GenerationException $exception) {
            return [Response::HTTP_BAD_GATEWAY, ['error' => $exception->getMessage()]];
        }

        return [Response::HTTP_OK, [
            'html' => $result->html,
            'cost' => $this->costs->amount($result->costUsd),
        ]];
    }

    private function denyUnlessMayGenerate(): void
    {
        $this->support->denyUnless(CmsResources::GENERATE, AccessLevel::Update, 'You are not allowed to use the generator.');
    }

    private function adminId(): int
    {
        return (int) $this->access->administratorId();
    }

    private static function optional(mixed $value): ?string
    {
        $value = \is_string($value) ? trim($value) : '';

        return '' === $value ? null : mb_substr($value, 0, 200);
    }
}

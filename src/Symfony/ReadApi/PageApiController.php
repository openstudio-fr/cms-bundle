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

use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Head\PageHeads;
use OpenStudio\CmsBundle\Page\PageResponder;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\ServedPage;
use OpenStudio\CmsBundle\Page\StandInPage;
use OpenStudio\CmsBundle\ReadApi\PagePayload;
use OpenStudio\CmsBundle\Symfony\Address\AddressAnswerKind;
use OpenStudio\CmsBundle\Symfony\Address\AddressResolution;
use OpenStudio\CmsBundle\Symfony\Address\PageAddressListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * A page by the path a visitor asks for: `GET /api/cms/page?path=/the-path`. No route attribute (Thelia reads every
 * attribute of the module folder): `SymfonyRoutes` declares it.
 *
 * The status of the HTTP answer is the status of the address (200, 404; 503 for a closed site is the listener's),
 * except a redirect: answered 200 with `status` 301 and `location` in the body and no `Location` header, so a
 * client never follows it to an HTML page.
 */
#[AsController]
final readonly class PageApiController
{
    public function __construct(
        private AddressResolution $resolution,
        private PageResponder $responder,
        private PublishedPageRepository $pages,
        private PageHeads $heads,
        private StandInPage $standIn,
        private PagePayload $payload,
        private Languages $languages,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $path = $request->query->all()['path'] ?? null;

        if (!\is_string($path) || !str_starts_with($path, '/')) {
            return ApiResponse::json($request, ['status' => 400], 400);
        }

        $answer = $this->resolution->resolve($request, $path);

        if (null === $answer) {
            return $this->notFound($request, $path);
        }

        if (AddressAnswerKind::Redirect === $answer->kind) {
            return $this->redirect($request, (string) $answer->location, $answer->pageId);
        }

        $pageId = (int) $answer->pageId;
        $locale = (string) $answer->locale;

        if ($this->responder->leavesForTheRoot($pageId, $locale, $path)) {
            return $this->redirect($request, $request->getSchemeAndHttpHost().$request->getBaseUrl().'/', $pageId);
        }

        $page = $this->pages->find($pageId, $locale);

        if (null === $page) {
            return $this->notFound($request, $path);
        }

        $this->serving($request, $pageId, $locale);

        return ApiResponse::json($request, $this->payload->of($page, $this->heads->of($page)), 200, CacheTags::forPage($pageId));
    }

    private function redirect(Request $request, string $location, ?int $pageId): JsonResponse
    {
        return ApiResponse::json($request, ['status' => 301, 'location' => $location], 200, null === $pageId ? null : CacheTags::forPage($pageId));
    }

    private function notFound(Request $request, string $path): JsonResponse
    {
        $locale = $this->languages->visitor()->locale;
        $page = $this->standIn->findFor($path, $locale);

        if (null === $page) {
            return ApiResponse::json($request, ['status' => 404], 404);
        }

        $this->serving($request, $page->id, $locale);

        return ApiResponse::json($request, $this->payload->of($page, $this->heads->of($page, standIn: true), 404, true), 404);
    }

    /**
     * The request names the page it answers for, as a served page does: the switcher reads it.
     */
    private function serving(Request $request, int $pageId, string $locale): void
    {
        $request->attributes->set(ServedPage::PAGE, $pageId);
        $request->attributes->set(PageAddressListener::LOCALE, $locale);
        $request->setLocale($locale);
    }
}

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
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\ReadApi\MenuPayload;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * A menu in a language: `GET /api/cms/menus/{code}?locale=fr_FR` (the language of the visitor when none is given).
 * A language the site does not offer is a 404; a menu that does not exist has no item, as `cms_menu()` gives. No
 * route attribute: `SymfonyRoutes` declares it.
 */
#[AsController]
final readonly class MenuApiController
{
    public function __construct(
        private MenuPayload $payload,
        private Languages $languages,
    ) {
    }

    public function __invoke(Request $request, string $code): JsonResponse
    {
        $asked = $request->query->all()['locale'] ?? null;
        $locale = \is_string($asked) && '' !== $asked ? $asked : $this->languages->visitor()->locale;

        if ([] === array_filter($this->languages->active(), static fn (Language $language): bool => $language->locale === $locale)) {
            return ApiResponse::json($request, ['status' => 404], 404);
        }

        return ApiResponse::json($request, $this->payload->of($code, $locale), 200, [CacheTags::SITE, CacheTags::MENUS]);
    }
}

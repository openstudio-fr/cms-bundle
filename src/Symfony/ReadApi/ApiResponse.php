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

use OpenStudio\CmsBundle\Http\PageCacheListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The answer of the read API: JSON, never indexed (a JSON is not a page of the site), and, when it is a page or a
 * menu a purge can drop, filed under the cache tags of the page (`PageCacheListener` shares it as it shares a page).
 */
final class ApiResponse
{
    /**
     * @param array<string, mixed> $payload
     * @param list<string>|null    $cacheTags the tags the answer is filed under, null for an answer no purge reaches
     */
    public static function json(Request $request, array $payload, int $status = 200, ?array $cacheTags = null): JsonResponse
    {
        $response = new JsonResponse($payload, $status);
        $response->setEncodingOptions(\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
        $response->headers->set('X-Robots-Tag', 'noindex');

        if (null !== $cacheTags) {
            $request->attributes->set(PageCacheListener::TAGS_ATTRIBUTE, $cacheTags);
        }

        return $response;
    }
}

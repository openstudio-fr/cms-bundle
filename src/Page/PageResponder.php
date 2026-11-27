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

namespace OpenStudio\CmsBundle\Page;

use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicyListener;
use OpenStudio\CmsBundle\Http\PageCacheListener;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Head\PageHeads;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Answers a request for a page of the site: the one rule of a served page, whichever host found the page.
 *
 * The host says which page and in which language; this says what comes back: the home page leaves its
 * own address for the root, a page not live in the language is a 404 (never another language), and a
 * page that is served has its head computed once, its robots header, its cache tags and its policy mark.
 */
final readonly class PageResponder
{
    public function __construct(
        private CmsSettings $settings,
        private PublishedPageRepository $pages,
        private CmsPageRenderer $renderer,
        private PageHeads $heads,
        private Languages $languages,
    ) {
    }

    public function respond(Request $request, int $pageId, string $locale): Response
    {
        // The home page is reachable both on "/" and on its own slug. Serving
        // the same content twice is duplicate content, so the slug redirects,
        // where the root answers in this language: a language the root does
        // not serve has its home page on that address only.
        if ($this->leavesForTheRoot($pageId, $locale, $request->getPathInfo())) {
            return new RedirectResponse($request->getBaseUrl().'/', Response::HTTP_MOVED_PERMANENTLY);
        }

        $page = $this->pages->find($pageId, $locale);

        if (null === $page) {
            // Serving another locale under this URL would index the wrong
            // language, so a page not published in the requested locale is a
            // 404, not a fallback.
            throw new NotFoundHttpException();
        }

        // The head is computed once: the theme and SEOne read it from the request.
        $head = $this->heads->of($page);
        $request->attributes->set(ServedPage::HEAD, $head);
        $request->attributes->set(ServedPage::PAGE, $pageId);

        $response = new Response($this->renderer->render($page, $head));

        if (null !== $head->robotsHeader) {
            $response->headers->set('X-Robots-Tag', $head->robotsHeader);
        }

        // The headers are written on kernel.response, once the session
        // listener has had its say about cookies: whether this answer may be
        // shared depends on them.
        $request->attributes->set(PageCacheListener::TAGS_ATTRIBUTE, CacheTags::forPage($pageId));
        ContentSecurityPolicyListener::mark($request);

        return $response;
    }

    /**
     * Whether the page, asked on this path, is the home page on an address that is not the root, in a language
     * the root answers in: the one case where the home leaves its own address.
     */
    public function leavesForTheRoot(int $pageId, string $locale, string $path): bool
    {
        return $pageId === $this->settings->homePageId() && '/' !== $path && $this->languages->rootServes($locale);
    }
}

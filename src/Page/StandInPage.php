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

use OpenStudio\CmsBundle\Http\ContentSecurityPolicyListener;
use OpenStudio\CmsBundle\Page\Head\PageHeads;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Vitrine\ReservedPaths;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page a site configures for an address that does not exist, so the 404 of a site is written by the
 * person who writes the site: which page answers (`find()`), and the answer (`respond()`).
 *
 * The page is served with the 404 status and `noindex`: a soft 404 answering 200 is worse than no custom
 * page at all. A host with no such page, or none in the language of the visitor, keeps its own 404.
 */
final readonly class StandInPage
{
    public function __construct(
        private CmsSettings $settings,
        private PublishedPageRepository $pages,
        private CmsPageRenderer $renderer,
        private PageHeads $heads,
        private LoggerInterface $logger,
    ) {
    }

    public function find(Request $request, string $locale): ?PublishedPage
    {
        return $this->findFor($request->getPathInfo(), $locale);
    }

    /**
     * The same, for a path that is not the one of the request (the read API answers for the path it was asked about).
     */
    public function findFor(string $path, string $locale): ?PublishedPage
    {
        // The back office and the API have their own answers, and neither wants
        // a themed page. Read as a first segment: a page addressed
        // `/administration-des-ventes` is not the back office.
        if (ReservedPaths::isReserved($path)) {
            return null;
        }

        $pageId = $this->settings->notFoundPageId();

        if (null === $pageId) {
            return null;
        }

        // Not published in this language: the host 404 is the honest fallback,
        // rather than a page in the wrong language.
        return $this->pages->find($pageId, $locale);
    }

    /**
     * Null when the page cannot be drawn: the host keeps the hand.
     */
    public function respond(Request $request, PublishedPage $page): ?Response
    {
        try {
            $head = $this->heads->of($page, standIn: true);
            $request->attributes->set(ServedPage::STAND_IN, $page->id);
            $request->attributes->set(ServedPage::PAGE, $page->id);
            $request->attributes->set(ServedPage::HEAD, $head);
            $body = $this->renderer->render($page, $head);
        } catch (\Throwable $throwable) {
            $request->attributes->remove(ServedPage::STAND_IN);
            $request->attributes->remove(ServedPage::PAGE);
            $request->attributes->remove(ServedPage::HEAD);

            // A 404 that turns into a 500 loses both the page and the status, so
            // the host keeps the hand, but silently swallowing the reason is
            // how a broken 404 page stays broken.
            $this->logger->warning('The CMS page configured for missing addresses could not be rendered: {reason}', [
                'reason' => $throwable->getMessage(),
                'page' => $page->id,
                'exception' => $throwable,
            ]);

            return null;
        }

        $response = new Response($body, Response::HTTP_NOT_FOUND);
        $response->headers->set('X-Robots-Tag', 'noindex');
        ContentSecurityPolicyListener::mark($request);

        return $response;
    }
}

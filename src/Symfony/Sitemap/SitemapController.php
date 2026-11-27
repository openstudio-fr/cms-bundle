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

namespace OpenStudio\CmsBundle\Symfony\Sitemap;

use OpenStudio\CmsBundle\Sitemap\SitemapUrls;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * `/sitemap.xml`: the pages in every advertised language, wrapped as the sitemap of Flexy is. The route
 * is declared by `SymfonyRoutes` (no attribute: Thelia would read it).
 */
#[AsController]
final readonly class SitemapController
{
    public function __construct(
        private SitemapUrls $urls,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n"
            .$this->urls->entries('', $request->getHost())."\n"
            .'</urlset>'."\n";

        return new Response($xml, Response::HTTP_OK, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}

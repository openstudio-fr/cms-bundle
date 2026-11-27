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

namespace OpenStudio\CmsBundle\Page\Head;

/**
 * The one JSON shape of a head: every public property of PageHead under its own name, the alternates and the
 * trail as lists of plain arrays. Written by hand, property by property, so a rename shows in the payload.
 */
final readonly class PageHeadNormalizer
{
    /**
     * @return array<string, mixed>
     */
    public function normalize(PageHead $head): array
    {
        return [
            'pageId' => $head->pageId,
            'locale' => $head->locale,
            'languageCode' => $head->languageCode,
            'title' => $head->title,
            'description' => $head->description,
            'metaRobots' => $head->metaRobots,
            'robotsHeader' => $head->robotsHeader,
            'canonical' => $head->canonical,
            'canonicalIsDefault' => $head->canonicalIsDefault,
            'alternates' => array_map(
                static fn (PageHeadAlternate $alternate): array => ['locale' => $alternate->locale, 'hreflang' => $alternate->hreflang, 'url' => $alternate->url],
                $head->alternates,
            ),
            'xDefault' => $head->xDefault,
            'shareTitle' => $head->shareTitle,
            'shareDescription' => $head->shareDescription,
            'shareImage' => $head->shareImage,
            'shareType' => $head->shareType,
            'twitterCard' => $head->twitterCard,
            'siteName' => $head->siteName,
            'structuredData' => $head->structuredData,
            'breadcrumb' => array_map(
                static fn (PageHeadCrumb $crumb): array => ['url' => $crumb->url, 'title' => $crumb->title],
                $head->breadcrumb,
            ),
            'standIn' => $head->standIn,
        ];
    }
}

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
 * Everything the head of a page says, for one page in one language, every address absolute.
 * Computed by PageHeads; a host hands it on (Thelia to SEOne and to its theme) or prints it
 * (the partial `front/partials/page-head.html.twig`).
 */
final readonly class PageHead
{
    /**
     * @param bool                    $canonicalIsDefault the canonical is the address of the page, not one a stand-in or an editor asked for
     * @param list<PageHeadAlternate> $alternates         the languages the page is advertised in, in the order of the site
     * @param array<string, mixed>    $structuredData     the WebPage of schema.org, the description as typed
     * @param list<PageHeadCrumb>     $breadcrumb         the trail, ancestors first and the page last; empty for the home page
     */
    public function __construct(
        public int $pageId,
        public string $locale,
        public string $languageCode,
        public string $title,
        public string $description,
        public ?string $metaRobots,
        public ?string $robotsHeader,
        public string $canonical,
        public bool $canonicalIsDefault,
        public array $alternates,
        public ?string $xDefault,
        public string $shareTitle,
        public string $shareDescription,
        public ?string $shareImage,
        public string $shareType,
        public string $twitterCard,
        public string $siteName,
        public array $structuredData,
        public array $breadcrumb,
        public bool $standIn,
    ) {
    }

    /**
     * The address of the page in the language of the head, when the page is advertised in it.
     */
    public function alternateOf(string $locale): ?PageHeadAlternate
    {
        foreach ($this->alternates as $alternate) {
            if ($alternate->locale === $locale) {
                return $alternate;
            }
        }

        return null;
    }
}

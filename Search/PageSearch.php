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

namespace TheliaCMS\Search;

use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Search\SearchExcerpt;
use OpenStudio\CmsBundle\Search\SearchResult;
use OpenStudio\CmsBundle\Search\SearchTerms;

/**
 * Searches the published pages of one locale.
 *
 * The query runs against `cms_page_search`, the plain text extracted when a
 * page was published, never against the HTML columns: a full-text index over
 * markup matches tag names and class names, and ranks a page by how much markup
 * it contains. The storage (`PageSearchRows`) answers with the pages a visitor
 * may be served; what is shown of each is decided here.
 *
 * A site with TntSearch installed can index the same rows for a better ranking;
 * this is what answers when it is not.
 */
final readonly class PageSearch
{
    public function __construct(
        private PageSearchRows $rows,
        private SearchExcerpt $excerpt = new SearchExcerpt(),
    ) {
    }

    /**
     * @return array{results: list<SearchResult>, total: int}
     */
    public function find(SearchTerms $terms, string $locale, int $page = 1, int $perPage = 10): array
    {
        if (!$terms->isSearchable()) {
            return ['results' => [], 'total' => 0];
        }

        $answer = $this->rows->search($terms->toBooleanQuery(), $locale, new \DateTimeImmutable(), $perPage, max(0, ($page - 1) * $perPage));

        $results = [];

        foreach ($answer->hits as $hit) {
            $results[] = new SearchResult(
                pageId: $hit->pageId,
                title: $hit->title,
                excerpt: $this->excerpt->around($hit->content, $terms),
            );
        }

        return ['results' => $results, 'total' => $answer->total];
    }
}

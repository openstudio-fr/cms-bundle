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

namespace OpenStudio\CmsBundle\Generation\Tool;

use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Page\Storage\PageListingFilter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;

/**
 * The pages of the site a page may link to: the ones online in the language
 * of the page being written, by a part of their title. The page being written
 * is left out: a page does not link to itself.
 */
final readonly class SearchPagesTool implements GeneratorToolInterface
{
    private const int LIMIT = 20;

    public function __construct(
        private PageRows $pages,
        private PageUrls $urls,
    ) {
    }

    public function name(): string
    {
        return 'search_pages';
    }

    public function description(): string
    {
        return 'Finds the pages of the site that are online in the language of the page, by a part of their title; an empty query lists them all. Use the url for an internal link, the id for a page reference.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['query' => ['type' => 'string', 'description' => 'A part of the title, or empty for every page.']],
            'required' => ['query'],
            'additionalProperties' => false,
        ];
    }

    public function run(array $input, GenerationRequest $request): string
    {
        $query = trim((string) ($input['query'] ?? ''));
        $locale = $request->locale;

        // The page being written is not one to link to; the document of a
        // catalogue item is not a page, and its id names no page.
        $excluding = GenerationTarget::TYPE_PAGE === $request->target->type ? $request->target->id : null;
        $now = new \DateTimeImmutable();
        $live = [];

        foreach ($this->pages->publishedListing($locale, new PageListingFilter(titleContains: '' === $query ? null : $query, excludingId: $excluding)) as $listed) {
            if (!$listed->page->isLive($now)) {
                continue;
            }

            $live[] = $listed;

            if (\count($live) >= self::LIMIT) {
                break;
            }
        }

        $urls = $this->urls->urls(array_map(static fn ($listed): int => $listed->page->id, $live), $locale);
        $found = [];

        foreach ($live as $listed) {
            $found[] = ['id' => $listed->page->id, 'title' => (string) $listed->texts->title, 'url' => $urls[$listed->page->id] ?? ''];
        }

        if ([] === $found) {
            return '' === $query ? 'The site has no other page online in this language yet.' : 'No page online matches.';
        }

        return json_encode($found, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }
}

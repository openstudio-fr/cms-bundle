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

namespace OpenStudio\CmsBundle\Page\Admin;

use OpenStudio\CmsBundle\Address\SiteBase;
use OpenStudio\CmsBundle\Http\Admin\AdminAssets;
use OpenStudio\CmsBundle\Locale\EditedLocale;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Page\PageTagColor;
use OpenStudio\CmsBundle\Page\PageTagRepository;
use OpenStudio\CmsBundle\Page\PageTypeDetails;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PublishedAccessibilityFinder;
use OpenStudio\CmsBundle\Page\SampleTextPageFinder;
use OpenStudio\CmsBundle\Page\StalePages;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredTag;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Everything the page listing renders, assembled in one place.
 *
 * The screen has two shapes and the choice between them is one rule: with a word
 * to look for, a state, a tag or a type to keep, or a sort, it is a list of results; with
 * nothing asked, it is the tree. Both produce the same kind of row, so the template has one table
 * and not two.
 */
final readonly class PageListPresenter
{
    public function __construct(
        private CmsSettings $settings,
        private CmsPageAdminRepository $pages,
        private PageFilterPresenter $filterBar,
        private SampleTextPageFinder $sampleTextPages,
        private PublishedAccessibilityFinder $accessibilityPages,
        private UrlGeneratorInterface $urls,
        private PageTagRepository $tags,
        private PageTypeRepository $types,
        private StalePages $stalePages,
        private SiteBase $siteBase,
        private AdminAssets $assets,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function present(PageFilters $filters, Language $language): array
    {
        $locale = $language->locale;
        $liveCount = $this->pages->countLive();
        $trashCount = $this->pages->countInTrash();
        // Read once for the whole screen: the filter bar, the chips and the
        // rows all name tags and types.
        $tags = $this->tags->all();
        $types = $this->types->allDetails();
        $tagNames = [];

        foreach ($tags as $tag) {
            $tagNames[$tag->id] = $tag->name;
        }

        $typeNames = array_map(static fn (PageTypeDetails $details): string => $details->title($locale), $types);

        $authors = $this->pages->authors();

        $filters = $filters->knowing($tagNames, $typeNames, $authors);
        // A page that is gone, in the bin or a model holds no page to list.
        $section = null === $filters->inside ? null : $this->pages->section($filters->inside, $locale);

        // Only a page that is asked for and not there is dropped: dropping a filter that was never set resets the page number.
        if (null !== $filters->inside && null === $section) {
            $filters = $filters->withoutFilter(PageFilters::INSIDE);
        }

        $filters = $this->unfoldSmallSite($filters, $liveCount);
        $results = $filters->isFiltering() ? $this->pages->results($locale, $filters) : null;
        $rows = null === $results ? $this->pages->branch($locale, $filters) : $results->rows;
        // The pages of one page, nothing else asked, are siblings in the order of
        // the site: they move like the rows of the tree.
        $siblings = null !== $results && $filters->isInsideOnly() ? $results : null;

        return [
            'is_filtering' => $filters->isFiltering(),
            'rows' => $this->rows($rows, $filters, $locale, null === $results, $this->stalePages->ids($locale, array_map(static fn (PageListRow $row): int => $row->id(), $rows)), $tags, $typeNames, $siblings),
            'results' => $results,
            'section' => null === $section ? null : $this->section($section, $filters, $locale),
            'reorderable' => null === $results || null !== $siblings,
            // A changed script is fetched again, not read from the cache of the browser.
            'tree_script_version' => $this->assets->version('assets/page-tree.js'),
            // Where a page dragged on the tree is dropped; rows move by drag where
            // their buttons move them.
            'place_url' => null === $results || null !== $siblings ? $this->placeUrlTemplate($filters, $locale) : null,
            'drag_script_version' => $this->assets->version('assets/page-drag.js'),
            'live_count' => $liveCount,
            'filters' => $this->filterBar->present($filters, $locale, $trashCount, $tagNames, $typeNames, $this->pages->statusCounts($locale), $authors, $section?->title),
            'filter_query' => $filters->toQueryParams(),
            // The selection is offered on the flat list only: on the tree, a
            // folded branch would go to the bin under a box nobody saw ticked.
            'bulk' => $filters->isFiltering() ? [
                'url' => $this->urls->generate('admin.cms.pages.bulk', [EditedLocale::PARAMETER => $locale, ...$filters->toQueryParams()]),
                'tags' => $tagNames,
                'no_tag' => PageBulkAction::NO_TAG,
                'language' => $language->title,
                // A changed script is fetched again, not read from the cache of the browser.
                'script_version' => $this->assets->version('assets/page-bulk.js'),
            ] : null,
            'edit_locale' => $locale,
            'home_page_id' => (int) $this->settings->homePageId(),
            'trash_count' => $trashCount,
            // Pages online with the installer text still on them. Named here
            // rather than only counted somewhere else: this is the screen
            // somebody opens to go and write them.
            'sample_text_pages' => $this->sampleTextPages->publishedPagesStillHoldingSampleText($locale),
            // Pages online with an image nobody described or a link that says
            // nothing: published before the check, or by a path that skips it.
            'accessibility_pages' => $this->accessibilityPages->publishedPagesWithProblems($locale),
            'page_templates' => $this->pageTemplates($locale, $types),
        ];
    }

    /**
     * The types a page can be started from: the ones that apply to pages, with
     * a model, a brief or fields. A type that is only a code is picked in the form of a page.
     *
     * @param array<string, PageTypeDetails> $types by code
     *
     * @return list<array{code: string, title: string, has_model: bool}>
     */
    private function pageTemplates(string $locale, array $types): array
    {
        $models = $this->types->modelIds();
        $templates = [];

        foreach ($types as $code => $details) {
            if (!$details->appliesToPages() || (!isset($models[$code]) && !$details->isTemplate())) {
                continue;
            }

            $templates[] = ['code' => $code, 'title' => $details->title($locale), 'has_model' => isset($models[$code])];
        }

        return $templates;
    }

    /**
     * What the head of the list says about the page whose pages it shows: the
     * way down to it, each step a list of its own, and where a new page starts
     * under it.
     *
     * @return array{id: int, title: string, trail: list<array{title: string, url: string}>, all_url: string, create_url: string, edit_url: string}
     */
    private function section(PageSection $section, PageFilters $filters, string $locale): array
    {
        // The new page and the settings come back to this list.
        $return = $filters->toReturnParameter();
        $returnQuery = null === $return ? [] : [PageFilters::RETURN => $return];

        return [
            'id' => $section->id,
            'title' => $section->title,
            'trail' => array_map(
                fn (array $step): array => ['title' => $step['title'], 'url' => $this->filterBar->listUrl($filters->inside($step['id']), $locale)],
                $section->trail,
            ),
            // The tree, with its branches as they were left.
            'all_url' => $this->filterBar->listUrl(new PageFilters(open: $filters->open, foldChosen: $filters->foldChosen), $locale),
            'create_url' => $this->urls->generate('admin.cms.pages.create', [EditedLocale::PARAMETER => $locale, 'parent' => $section->id, ...$returnQuery]),
            'edit_url' => $this->route('admin.cms.pages.edit', $section->id, $locale, extra: $returnQuery),
        ];
    }

    /**
     * A site nobody needs to fold is not folded.
     *
     * Adding branches to the listing must not cost a click to the sites that were
     * fine without them, so under a few dozen pages the whole tree opens by
     * itself. Once the editor folds something, that choice is in the address and
     * this stops applying.
     */
    private function unfoldSmallSite(PageFilters $filters, int $liveCount): PageFilters
    {
        if ($filters->isFiltering() || $filters->foldChosen || $liveCount > PageFilters::OPEN_EVERYTHING_UNDER) {
            return $filters;
        }

        return $filters->withEverythingOpen($this->pages->branchingPageIds());
    }

    /**
     * @param list<PageListRow>     $rows
     * @param array<int, true>      $stale     the pages to translate again in this language, by id
     * @param list<StoredTag>       $allTags   every tag of the site, read once for the whole listing:
     *                                         asking each page for its tag would be a query per line
     * @param array<string, string> $typeNames the names of the page types, by code
     * @param PageResults|null      $siblings  the results when they are the pages of one page and nothing else, which move among themselves
     *
     * @return list<array<string, mixed>>
     */
    private function rows(array $rows, PageFilters $filters, string $locale, bool $isTree, array $stale, array $allTags, array $typeNames, ?PageResults $siblings = null): array
    {
        $firstOfParent = [];
        $lastOfParent = [];
        $tags = [];

        foreach ($allTags as $tag) {
            $color = PageTagColor::fromStored($tag->color, $tag->textColor);
            $tags[$tag->id] = [
                'name' => $tag->name,
                'badge' => PageTagColor::badgeClassOf($color),
                'badge_style' => PageTagColor::badgeStyleOf($color),
            ];
        }

        // Siblings always come out of the tree walk together and in position
        // order, so the ends of each group are the pages that cannot move
        // further. Computed here rather than asked per row: the alternative is a
        // query per line to find out whether a page is the last of its siblings.
        foreach ($rows as $index => $row) {
            $parent = $row->page->parent;
            $firstOfParent[$parent] ??= $index;
            $lastOfParent[$parent] = $index;
        }

        $presented = [];
        $titles = [];
        // The screens a row opens carry the state of the list, so their "back to
        // the list" lands on this list and not on the folded tree.
        $return = $filters->toReturnParameter();
        $returnQuery = null === $return ? [] : [PageFilters::RETURN => $return];

        foreach ($rows as $index => $row) {
            $parent = $row->page->parent;
            $id = $row->id();
            // Among the pages of one page, the ends are those of all of them, not
            // of the page of results on screen.
            $rank = null === $siblings ? null : ($siblings->page - 1) * $siblings->perPage + $index;

            $localTitle = trim((string) $row->texts->title);
            // A branch comes after its page: the title of a parent is known by then.
            $titles[$id] = $this->title($row);

            $presented[] = [
                'id' => $id,
                'title' => $this->title($row),
                // True when the name on screen comes from another language, so the
                // row can say the page still has to be written in this one.
                'is_untranslated' => '' === $localTitle,
                // Written from another language whose draft changed since.
                'is_stale_translation' => isset($stale[$id]),
                'address' => $row->address,
                // Opened from the list only when visitors can read it: the
                // address of a page that is not online answers nothing.
                'public_url' => $row->status->isOnline() && '' !== $row->address ? $this->siteBase->absolute($row->address, $locale) : null,
                'depth' => $row->depth,
                'level' => $row->depth + 1,
                'child_count' => $row->childCount,
                'is_open' => $row->isOpen,
                'status_label' => $row->status->label(),
                'status_badge' => $row->status->badgeClass(),
                // The listing marks a hidden page once. Which of the two marks it
                // keeps is decided here, on the enum, and not in the template on
                // the text of a label that translation would change.
                'is_unpublished' => PageStatus::Unpublished === $row->status,
                'visible' => 1 === $row->page->visible,
                // Each page above, a link to the list of its pages.
                'ancestors' => array_map(
                    fn (int $ancestorId, string $title): array => ['title' => $title, 'url' => $this->filterBar->listUrl($filters->inside($ancestorId), $locale)],
                    $row->ancestorIds,
                    $row->ancestorTitles,
                ),
                'children_url' => $row->hasChildren() ? $this->filterBar->listUrl($filters->inside($id), $locale) : null,
                'anchor' => self::rowAnchor($id),
                // The page a row dropped before or after this one goes under.
                'parent_id' => $parent,
                // The pages of the branch the tree leaves out after this one.
                'more' => $row->moreSiblings > 0 ? [
                    'count' => $row->moreSiblings,
                    'parent_id' => $parent,
                    'parent_title' => $titles[$parent] ?? '',
                    'url' => $this->filterBar->listUrl($filters->inside($parent), $locale),
                ] : null,
                'tag' => $tags[(int) $row->page->tagId]['name'] ?? null,
                'tag_badge' => $tags[(int) $row->page->tagId]['badge'] ?? PageTagColor::NO_COLOR_BADGE,
                'tag_badge_style' => $tags[(int) $row->page->tagId]['badge_style'] ?? '',
                'modified_at' => $row->modifiedAt,
                // A type the site no longer describes is named by its code.
                'type' => $typeNames[$row->page->pageType] ?? $row->page->pageType,
                'toggle_url' => $row->hasChildren() ? $this->filterBar->toggleUrl($filters, $locale, $id) : null,
                'edit_url' => $this->route('admin.cms.pages.edit', $id, $locale, extra: $returnQuery),
                // The content editor is another lot's screen: a host that does not serve it yet has no link to it.
                'builder_url' => $this->routeOrNull('admin.cms.pages.content.edit', $id, $locale, extra: $returnQuery),
                // The actions that come back to this screen carry the state of it
                // in their address, so acting on a row does not fold the tree the
                // editor just opened or drop the search they are working from.
                'visibility_url' => $this->route('admin.cms.pages.visibility', $id, $locale, $filters),
                'delete_url' => $this->route('admin.cms.pages.delete', $id, $locale, $filters),
                'move_up_url' => $this->moveUrl($id, 'up', $locale, $filters),
                'move_down_url' => $this->moveUrl($id, 'down', $locale, $filters),
                // Reordering is only offered on the tree: a position moved from a
                // list of results would be a position among siblings the editor
                // cannot see.
                'can_move_up' => null !== $rank ? $rank > 0 : $isTree && $firstOfParent[$parent] !== $index,
                'can_move_down' => null !== $rank ? $rank < $siblings->total - 1 : $isTree && ($lastOfParent[$parent] !== $index || $row->moreSiblings > 0),
            ];
        }

        return $presented;
    }

    /**
     * The list a page was just moved on, loaded again where the page now is.
     *
     * On the tree, the branches above it are opened: dropped inside a folded
     * page, it would otherwise vanish from the screen. A small site shows every
     * branch until the editor folds one, and opening a few would fold the rest.
     * On the pages of one page, a page that went inside another one is no longer
     * on it: the list lands on the page it went into.
     */
    public function listShowing(StoredPage $page, PageFilters $filters, string $locale): string
    {
        $id = $page->id;

        if ($filters->isFiltering()) {
            $row = null === $filters->inside || $filters->inside === $page->parent ? $id : $page->parent;

            return $this->filterBar->listUrl($filters, $locale).'#'.self::rowAnchor($row);
        }

        $folded = array_values(array_filter(
            array_map(static fn (StoredPage $ancestor): int => $ancestor->id, $this->pages->ancestorsOf($page)),
            static fn (int $ancestor): bool => !$filters->isOpen($ancestor),
        ));
        $everythingShown = !$filters->foldChosen && $this->pages->countLive() <= PageFilters::OPEN_EVERYTHING_UNDER;

        if ([] !== $folded && !$everythingShown) {
            $filters = $filters->opening(...$folded);
        }

        return $this->filterBar->listUrl($filters, $locale).'#'.self::rowAnchor($id);
    }

    /**
     * The address the drop of a drag on the tree is sent to, `{id}` standing
     * for the page dragged: the state of the list travels with it, so the list
     * comes back as the editor had it.
     */
    private function placeUrlTemplate(PageFilters $filters, string $locale): string
    {
        $generated = $this->urls->generate('admin.cms.pages.place', [
            'id' => 0,
            EditedLocale::PARAMETER => $locale,
            ...$filters->toQueryParams(),
        ]);

        return str_replace('/0/place', '/{id}/place', $generated);
    }

    /**
     * The id of the row of a page on the list, which a link or a redirection
     * names to land on it.
     */
    public static function rowAnchor(int $pageId): string
    {
        return 'cms-page-'.$pageId;
    }

    /**
     * The name the row shows: the title in the language being edited, the title in
     * another language when there is none, and the identifier only when the page
     * has never been given a name at all.
     */
    private function title(PageListRow $row): string
    {
        $title = trim((string) $row->texts->title);

        if ('' !== $title) {
            return $title;
        }

        return $row->titleInAnotherLanguage ?? '#'.$row->id();
    }

    /**
     * @param array<string, string> $extra
     */
    private function route(string $name, int $id, string $locale, ?PageFilters $filters = null, array $extra = []): string
    {
        return $this->urls->generate($name, [
            'id' => $id,
            EditedLocale::PARAMETER => $locale,
            ...$filters?->toQueryParams() ?? [],
            ...$extra,
        ]);
    }

    /**
     * @param array<string, string> $extra
     */
    private function routeOrNull(string $name, int $id, string $locale, array $extra = []): ?string
    {
        try {
            return $this->route($name, $id, $locale, extra: $extra);
        } catch (RouteNotFoundException) {
            return null;
        }
    }

    private function moveUrl(int $id, string $direction, string $locale, PageFilters $filters): string
    {
        return $this->urls->generate('admin.cms.pages.move', [
            'id' => $id,
            'direction' => $direction,
            EditedLocale::PARAMETER => $locale,
            ...$filters->toQueryParams(),
        ]);
    }
}

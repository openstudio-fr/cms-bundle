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

namespace TheliaCMS\Catalogue\Admin;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Content\Kind\ContentKinds;
use OpenStudio\CmsBundle\Content\Kind\UnknownContentKindException;
use OpenStudio\CmsBundle\Content\Pipeline\PlaceholderContentChecker;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Page\Field\PageFields;
use OpenStudio\CmsBundle\Page\PageAuthorship;
use OpenStudio\CmsBundle\Page\PageInvalidator;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Search\SearchTextExtractor;
use TheliaCMS\Catalogue\CatalogueItem;
use TheliaCMS\Catalogue\CatalogueItemType;
use TheliaCMS\Content\Editing\ContentTarget;
use TheliaCMS\Page\Admin\CmsActivityLog;
use TheliaCMS\Page\Admin\KindContentTarget;
use TheliaCMS\Page\Admin\PageContentTarget;
use TheliaCMS\Page\Admin\PageRevisionStore;
use TheliaCMS\Page\CmsUrlService;
use TheliaCMS\Webhook\PageWebhooks;

/**
 * Builds the `ContentTarget` of a page or of a catalogue item for the shared
 * writer, with the services each family needs. It names both families, so it
 * lives outside `Content/`, on the side that already depends on `Page`.
 */
final readonly class ContentTargets
{
    public function __construct(
        private CmsActivityLog $activityLog,
        private PageInvalidator $invalidator,
        private PageFields $fields,
        private PlaceholderContentChecker $placeholders,
        private SearchTextExtractor $searchText,
        private PageRevisionStore $pageRevisions,
        private ItemContentRows $itemContents,
        private CachePurger $httpCache,
        private ItemRevisionStore $itemRevisions,
        private CmsUrlService $urls,
        private PageAuthorship $authorship,
        private ContentKinds $kinds,
        private PageWebhooks $webhooks,
        private PageContentRows $pageContents,
        private PageRows $pages,
        private PageSearchRows $pageSearch,
    ) {
    }

    /**
     * A content of a kind a module declares (the header zone is one) is a page
     * that goes online where its kind says, not at an address: it has a target
     * of its own. A hidden content whose kind no active module declares has
     * none: treated as a page it would be given an address and a line of the
     * search.
     *
     * @throws UnknownContentKindException when the page is a hidden content of a kind no active module declares
     */
    public function forPage(int $pageId, string $locale): ContentTarget
    {
        $page = $this->pages->find($pageId) ?? throw new \InvalidArgumentException(\sprintf('No CMS page #%d.', $pageId));

        if ($this->kinds->isOrphan($page)) {
            throw UnknownContentKindException::forPage($pageId);
        }

        $target = $this->pageTarget($pageId, $locale);
        $kind = $this->kinds->of($page);

        return null === $kind ? $target : new KindContentTarget($target, $pageId, $kind, $locale, $this->activityLog, $this->httpCache);
    }

    private function pageTarget(int $pageId, string $locale): PageContentTarget
    {
        return new PageContentTarget($pageId, $locale, $this->activityLog, $this->invalidator, $this->fields, $this->placeholders, $this->searchText, $this->pageRevisions, $this->urls, $this->authorship, $this->webhooks, $this->pageContents, $this->pages, $this->pageSearch);
    }

    public function forItem(CatalogueItem $item): ItemContentTarget
    {
        return $this->forItemKey($item->type, $item->id, $item->locale);
    }

    /** For the callers that hold the type, the id and the language, not the item. */
    public function forItemKey(CatalogueItemType $type, int $id, string $locale): ItemContentTarget
    {
        return new ItemContentTarget($type, $id, $locale, $this->itemContents, $this->activityLog, $this->httpCache, $this->itemRevisions);
    }
}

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

namespace OpenStudio\CmsBundle\Menu;

use OpenStudio\CmsBundle\Address\PublicPageUrls;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenuEntry;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\Storage\PageRows;

/**
 * Turns a stored menu entry into the label and the address it has in one
 * locale, or says why it has none.
 *
 * The same answer drives both sides: the front office drops entries that are
 * not usable, the menu screen shows them with the reason. A menu that silently
 * loses a link when a page is unpublished is a menu nobody trusts.
 */
final readonly class MenuTargetResolver
{
    public function __construct(
        private MenuAddress $addresses,
        private PublishedPageRepository $pages,
        private PublicPageUrls $urls,
        private PageRows $pageRows,
        private CatalogueMenuTargets $catalogue,
    ) {
    }

    public function resolve(StoredMenuEntry $item, string $locale): ResolvedTarget
    {
        $label = trim((string) $item->labelIn($locale));
        $type = MenuTargetType::fromStorage($item->targetType);
        $targetId = (int) $item->targetId;

        return match ($type) {
            MenuTargetType::Page => $this->page($targetId, $locale, $label),
            MenuTargetType::Content, MenuTargetType::Folder, MenuTargetType::Category, MenuTargetType::Product => $this->catalogue($type, $targetId, $locale, $label),
            MenuTargetType::Url => $this->address($item, $label),
            MenuTargetType::None => $this->heading($label),
        };
    }

    private function page(int $pageId, string $locale, string $label): ResolvedTarget
    {
        $page = $this->pageRows->find($pageId);

        if (null === $page || null !== $page->deletedAt) {
            return new ResolvedTarget($label, null, MenuTargetIssue::TargetMissing);
        }

        $title = trim((string) $this->pageRows->textsIn($pageId, $locale)->title);

        // Same check as the front-office renderer, so a menu never links to a
        // page that answers 404: visible, inside its publication window, and
        // published in this very locale.
        if (!$this->pages->isReachable($pageId, $locale)) {
            return new ResolvedTarget($label ?: $title, null, MenuTargetIssue::TargetOffline, $title);
        }

        // The home page is served on the root of the site and its own address
        // redirects there: linking to the root spares the redirect and lets the
        // entry be current on the home page.
        return $this->linked($label, $title, $this->urls->url($pageId, $locale));
    }

    private function catalogue(MenuTargetType $type, int $id, string $locale, string $label): ResolvedTarget
    {
        $item = $this->catalogue->find($type, $id, $locale);

        if (null === $item) {
            return new ResolvedTarget($label, null, MenuTargetIssue::TargetMissing);
        }

        $title = trim($item->title);

        if (!$item->visible) {
            return new ResolvedTarget($label ?: $title, null, MenuTargetIssue::TargetOffline, $title);
        }

        return $this->linked($label, $title, $item->url);
    }

    private function address(StoredMenuEntry $item, string $label): ResolvedTarget
    {
        $raw = trim((string) $item->url);

        if ('' === $raw) {
            return new ResolvedTarget($label, null, MenuTargetIssue::AddressMissing);
        }

        $url = $this->addresses->normalize($raw);

        if (null === $url) {
            return new ResolvedTarget($label, null, MenuTargetIssue::AddressNotAllowed);
        }

        if ('' === $label) {
            return new ResolvedTarget($raw, $url, MenuTargetIssue::LabelMissing);
        }

        return new ResolvedTarget($label, $url);
    }

    private function heading(string $label): ResolvedTarget
    {
        if ('' === $label) {
            return new ResolvedTarget('', null, MenuTargetIssue::LabelMissing);
        }

        return new ResolvedTarget($label, null);
    }

    /**
     * An entry pointing at a live row: its own label wins, the target title
     * fills in, and a target with no address yet is reported rather than
     * rendered as a dead link.
     */
    private function linked(string $label, string $title, ?string $url): ResolvedTarget
    {
        $text = '' !== $label ? $label : $title;

        if (null === $url || '' === $url) {
            return new ResolvedTarget($text, null, MenuTargetIssue::TargetHasNoUrl, $title);
        }

        if ('' === $text) {
            return new ResolvedTarget('', $url, MenuTargetIssue::LabelMissing, $title);
        }

        return new ResolvedTarget($text, $url, null, $title);
    }
}

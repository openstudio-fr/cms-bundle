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

namespace OpenStudio\CmsBundle\Media\Admin;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentRows;
use OpenStudio\CmsBundle\Media\Icon\IconName;
use OpenStudio\CmsBundle\Media\Icon\IconNames;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;

/**
 * Which pages use which image.
 *
 * Editors delete images they believe unused, and a deleted image leaves broken
 * pictures behind. An image reaches a page two ways: as a URL inside its stored
 * HTML, which has no join to make, so the contents are read once and scanned in
 * memory for every image at a time — one query for a whole grid rather than one
 * per card — and as the image of the page, read from its column. The document
 * of a catalogue item uses an image the same way the content of a page does.
 * An image named as an icon is also used where a document cites its name
 * (`"cms:<name>"`), a draft included: the drawing is written into the page
 * when it is saved, so no URL of the image ever shows it. So is it where the
 * template of a component of the site writes `cms_icon('cms:<name>')`.
 */
final readonly class MediaUsageFinder
{
    public function __construct(
        private IconNames $icons,
        private PageReportRows $pageReports,
        private ItemContentRows $itemRows,
        private PageRows $pages,
        private ComponentRows $components,
    ) {
    }

    /**
     * Number of live pages using each image, keyed by image id.
     *
     * @param list<int> $imageIds
     *
     * @return array<int, int>
     */
    public function countsFor(array $imageIds): array
    {
        // Page ids as keys: a page holding the image in two languages, or in its
        // content and as its image, is one page using it.
        $pagesByImage = array_fill_keys($imageIds, []);
        $iconNames = $this->iconNames();

        foreach ($this->pageContents() as $content) {
            foreach ($imageIds as $imageId) {
                if ($this->references($content['html'], $imageId, $iconNames)) {
                    $pagesByImage[$imageId][$content['pageId']] = true;
                }
            }
        }

        foreach ($this->pagesShowing($imageIds) as $pageId => $imageId) {
            $pagesByImage[$imageId][$pageId] = true;
        }

        foreach ($this->itemContents() as $content) {
            foreach ($imageIds as $imageId) {
                if ($this->references($content['html'], $imageId, $iconNames)) {
                    $pagesByImage[$imageId][$content['type']->value.'-'.$content['id']] = true;
                }
            }
        }

        foreach ($this->componentTemplates() as $component) {
            foreach ($imageIds as $imageId) {
                if (isset($iconNames[$imageId]) && IconName::isQuotedIn($component['template'], $iconNames[$imageId])) {
                    $pagesByImage[$imageId]['component-'.$component['code']] = true;
                }
            }
        }

        return array_map(\count(...), $pagesByImage);
    }

    /**
     * Codes of the components of the site whose template cites an icon.
     *
     * @return list<string>
     */
    public function componentsUsing(int $imageId): array
    {
        $name = $this->iconNames()[$imageId] ?? null;

        if (null === $name) {
            return [];
        }

        $codes = [];

        foreach ($this->componentTemplates() as $component) {
            if (IconName::isQuotedIn($component['template'], $name)) {
                $codes[] = $component['code'];
            }
        }

        return $codes;
    }

    /**
     * Live pages using an image, with the locales they use it in, by page id; the title in a language when one is
     * asked (null for a page that holds none in it, or when none is asked).
     *
     * @return list<array{pageId: int, title: ?string, locales: list<string>}>
     */
    public function pagesUsing(int $imageId, ?string $titlesIn = null): array
    {
        $localesByPage = [];
        $iconNames = $this->iconNames();

        foreach ($this->pageContents() as $content) {
            if (!$this->references($content['html'], $imageId, $iconNames)) {
                continue;
            }

            $localesByPage[$content['pageId']][] = $content['locale'];
        }

        // The image of a page is the same in every language, so it names none.
        foreach (array_keys($this->pagesShowing([$imageId])) as $pageId) {
            $localesByPage[$pageId] ??= [];
        }

        if ([] === $localesByPage) {
            return [];
        }

        ksort($localesByPage);
        $titles = null === $titlesIn ? [] : $this->pages->titlesIn(array_keys($localesByPage), $titlesIn);
        $usages = [];

        foreach ($localesByPage as $pageId => $locales) {
            $usages[] = ['pageId' => $pageId, 'title' => $titles[$pageId] ?? null, 'locales' => $locales];
        }

        return $usages;
    }

    /**
     * Catalogue items whose document uses an image, with the locales they
     * use it in.
     *
     * @return list<array{type: CatalogueItemType, id: int, locales: list<string>}>
     */
    public function itemsUsing(int $imageId): array
    {
        $usages = [];
        $iconNames = $this->iconNames();

        foreach ($this->itemContents() as $content) {
            if (!$this->references($content['html'], $imageId, $iconNames)) {
                continue;
            }

            $key = $content['type']->value.'-'.$content['id'];
            $usages[$key] ??= ['type' => $content['type'], 'id' => $content['id'], 'locales' => []];
            $usages[$key]['locales'][] = $content['locale'];
        }

        return array_values($usages);
    }

    /**
     * Number of live pages, catalogue items and components of the site using
     * an image.
     */
    public function useCount(int $imageId): int
    {
        return \count($this->pagesUsing($imageId)) + \count($this->itemsUsing($imageId)) + \count($this->componentsUsing($imageId));
    }

    /**
     * The Twig template of every component of the site, draft or ready.
     *
     * @return list<array{code: string, template: string}>
     */
    private function componentTemplates(): array
    {
        $templates = [];

        foreach ($this->components->all() as $component) {
            if (null !== $component->template) {
                $templates[] = ['code' => $component->code, 'template' => $component->template];
            }
        }

        return $templates;
    }

    /**
     * Stored content of every page not in the bin, one row per locale.
     *
     * Four columns, not one. The draft counts as a use — an image referenced
     * by an unpublished draft is still expected to be there when that draft
     * goes live — and the documents are read too: an image a section names in
     * its props is in the document before any rendering shows it. Missing a
     * use would let an editor delete an image out from under a page.
     *
     * @return list<array{pageId: int, locale: string, html: string}>
     */
    private function pageContents(): array
    {
        $contents = [];

        foreach ($this->pageReports->contentsOutOfTheBin() as $row) {
            $contents[] = [
                'pageId' => $row->pageId,
                'locale' => $row->locale,
                'html' => (string) $row->draftHtml.(string) $row->publishedHtml.(string) $row->draftDocument.(string) $row->publishedDocument,
            ];
        }

        return $contents;
    }

    /**
     * Stored documents of the catalogue items, one row per locale, the four
     * columns read as for a page.
     *
     * @return list<array{type: CatalogueItemType, id: int, locale: string, html: string}>
     */
    private function itemContents(): array
    {
        $contents = [];

        foreach ($this->itemRows->all() as $row) {
            $type = CatalogueItemType::tryFrom($row->itemType);

            if (null === $type) {
                continue;
            }

            $contents[] = [
                'type' => $type,
                'id' => $row->itemId,
                'locale' => $row->locale,
                'html' => (string) $row->draftHtml.(string) $row->publishedHtml.(string) $row->draftDocument.(string) $row->publishedDocument,
            ];
        }

        return $contents;
    }

    /**
     * Live pages whose image is one of these, as page id => image id.
     *
     * @param list<int> $imageIds
     *
     * @return array<int, int>
     */
    private function pagesShowing(array $imageIds): array
    {
        return $this->pages->showing($imageIds);
    }

    /**
     * @param array<int, string> $iconNames the icon name of each image that has one, by image id
     */
    private function references(string $html, int $imageId, array $iconNames): bool
    {
        // An icon is cited by its name in a document, quotes included so that
        // `cms:arrow` is not found in `cms:arrow-left`.
        if (isset($iconNames[$imageId]) && str_contains($html, '"'.IconName::prefixed($iconNames[$imageId]).'"')) {
            return true;
        }

        // The editor project is JSON, and a JSON encoder is free to write the
        // slashes of a URL escaped.
        $html = str_replace('\\/', '/', $html);

        // A video is served from a route of its own, which ends on its id.
        return str_contains($html, '/image-library/'.$imageId.'/') || str_contains($html, '/video-library/'.$imageId.'.mp4');
    }

    /**
     * @return array<int, string>
     */
    private function iconNames(): array
    {
        return $this->icons->namesByImage();
    }
}

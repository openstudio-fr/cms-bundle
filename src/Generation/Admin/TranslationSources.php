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

namespace OpenStudio\CmsBundle\Generation\Admin;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\ItemContentRepository;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\TranslationFreshness;
use OpenStudio\CmsBundle\Content\Editing\TranslationSource;
use OpenStudio\CmsBundle\Generation\PageHeader;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;

/**
 * The languages a target holds a draft in, other than the one on screen:
 * what the screen offers to write this language from, when it holds nothing
 * yet. Only languages the shop has switched on, in their order.
 */
final readonly class TranslationSources
{
    public function __construct(
        private Languages $languages,
        private ItemContentRepository $items,
        private TranslationFreshness $freshness,
        private PageRows $pages,
        private PageContentRows $contents,
    ) {
    }

    /**
     * @return list<array{locale: string, label: string}>
     */
    public function forPage(int $pageId, string $locale): array
    {
        $drafts = [];

        foreach ($this->contents->locales($pageId) as $contentLocale) {
            $drafts[$contentLocale] = $this->contents->find($pageId, $contentLocale)?->draftDocument;
        }

        return $this->sources($drafts, $locale);
    }

    /**
     * The draft of the page in a language, with the fingerprint of its words
     * as it is read now.
     */
    public function pageSource(int $pageId, string $sourceLocale): ?TranslationSource
    {
        return $this->fingerprinted(
            Document::fromJson($this->contents->find($pageId, $sourceLocale)?->draftDocument),
            PageHeader::of($this->pages->textsIn($pageId, $sourceLocale))->byColumn(),
        );
    }

    /**
     * The header of the page in a language, null when it says nothing there.
     */
    public function pageHeader(int $pageId, string $sourceLocale): ?PageHeader
    {
        $header = PageHeader::of($this->pages->textsIn($pageId, $sourceLocale));

        return $header->isEmpty() ? null : $header;
    }

    /**
     * @return list<array{locale: string, label: string}>
     */
    public function forItem(CatalogueItemType $type, int $id, string $locale): array
    {
        return $this->sources($this->items->draftsByLocale($type, $id), $locale);
    }

    public function itemSource(CatalogueItemType $type, int $id, string $sourceLocale): ?TranslationSource
    {
        return $this->fingerprinted($this->items->draftDocument($type, $id, $sourceLocale));
    }

    /**
     * @param array<string, string|null>|null $header the words of the header of the content, null for one that has none to follow
     */
    private function fingerprinted(?Document $document, ?array $header = null): ?TranslationSource
    {
        return null === $document ? null : $this->freshness->source($document, $header);
    }

    /**
     * @param array<string, string|null> $drafts the draft document by locale
     *
     * @return list<array{locale: string, label: string}>
     */
    private function sources(array $drafts, string $locale): array
    {
        $sources = [];

        foreach ($this->languages->active() as $language) {
            $candidate = $language->locale;

            if ($candidate === $locale || !self::holdsSomething($drafts[$candidate] ?? null)) {
                continue;
            }

            $sources[] = ['locale' => $candidate, 'label' => $language->title];
        }

        return $sources;
    }

    private static function holdsSomething(?string $json): bool
    {
        $document = Document::fromJson($json);

        return $document instanceof Document && !$document->isEmpty();
    }
}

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

namespace OpenStudio\CmsBundle\Catalogue;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemRevisionRows;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemContent;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\Storage\ContentStepRows;

/**
 * Reads the documents of the items of the catalogue, and forgets them with the item.
 */
final readonly class ItemContentRepository
{
    public function __construct(
        private ContentStepRows $steps,
        private ItemContentRows $contents,
        private ItemRevisionRows $revisions,
        private ItemTemplateRows $templates,
    ) {
    }

    public function find(CatalogueItemType $type, int $id, string $locale): ?StoredItemContent
    {
        return $this->contents->find(new ContentKey($type->value, $id, $locale));
    }

    public function draftDocument(CatalogueItemType $type, int $id, string $locale): ?Document
    {
        return Document::fromJson($this->find($type, $id, $locale)?->draftDocument);
    }

    /**
     * What the front shows of the item in this language: the published
     * rendering, or nothing while no document went online.
     */
    public function publishedHtml(CatalogueItemType $type, int $id, string $locale): ?string
    {
        $html = $this->find($type, $id, $locale)?->publishedHtml;

        return null === $html || '' === trim($html) ? null : $html;
    }

    /**
     * @return array<string, string|null> the draft document of the item by locale
     */
    public function draftsByLocale(CatalogueItemType $type, int $id): array
    {
        return $this->contents->draftsByLocale($type->value, $id);
    }

    /**
     * Forgets everything the module holds of an item the shop deleted: no
     * foreign key ties the two (docs/adr/0011), so nothing else would.
     */
    public function forget(CatalogueItemType $type, int $id): void
    {
        $this->contents->removeOfItem($type->value, $id);
        $this->revisions->removeOfItem($type->value, $id);
        $this->steps->removeOfContent($type->value, $id);
        $this->templates->removeOfItem($type->value, $id);
    }
}

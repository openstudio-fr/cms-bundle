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

namespace OpenStudio\CmsBundle\Generation;

use OpenStudio\CmsBundle\Catalogue\CatalogueItem;
use OpenStudio\CmsBundle\Catalogue\ItemFields;
use OpenStudio\CmsBundle\Catalogue\ItemTemplates;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Page\Field\PageFields;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;

/**
 * The target of a generation for a page, its type read as a template: what
 * the screens and the command hand the generator.
 */
final readonly class GenerationTargets
{
    public function __construct(
        private PageTypeRepository $types,
        private PageFields $fields,
        private PageRows $pages,
        private PageContentRows $contents,
        private ItemTemplates $itemTemplates,
        private ItemFields $itemFields,
    ) {
    }

    /**
     * @throws \InvalidArgumentException when the page does not exist
     */
    public function forPage(int $pageId, string $locale): GenerationTarget
    {
        $page = $this->pages->find($pageId) ?? throw new \InvalidArgumentException(\sprintf('No page #%d.', $pageId));
        $texts = $this->pages->textsIn($pageId, $locale);
        $details = $this->types->details($page->pageType);

        return GenerationTarget::page($page, $texts, $details, $this->fields->valuesFrom($page, $texts, $details->fields()), $this->modelDocument($page, $locale));
    }

    public function forItem(CatalogueItem $item): GenerationTarget
    {
        $template = $this->itemTemplates->of($item->type, $item->id);

        return null === $template
            ? GenerationTarget::item($item)
            : GenerationTarget::item(
                $item,
                $template,
                $this->itemTemplates->modelDraft($template, $item->locale)?->document,
                $this->itemFields->of($item->type, $item->id, $item->locale)->draft,
            );
    }

    /**
     * The demo of the type, in this language: what a page of the type
     * written from a brief follows the structure of.
     */
    private function modelDocument(StoredPage $page, string $locale): ?Document
    {
        // The model of a type is the demo others follow, the header zone follows none.
        if (0 !== $page->model) {
            return null;
        }

        $modelId = $this->types->modelIds()[$page->pageType] ?? null;

        if (null === $modelId) {
            return null;
        }

        $document = Document::fromJson($this->contents->find($modelId, $locale)?->draftDocument);

        return null === $document || $document->isEmpty() ? null : $document;
    }
}

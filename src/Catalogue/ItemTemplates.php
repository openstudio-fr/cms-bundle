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

use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Page\Field\PageFields;
use OpenStudio\CmsBundle\Page\ModelDraft;
use OpenStudio\CmsBundle\Page\PageTypeDetails;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;

/**
 * The page template an item of the catalogue follows, the ones it may be given, and the model it can start from.
 * Giving an item a template, another one or none never touches its sections. Another template keeps the values of the
 * fields it also has; no template at all forgets them, online ones included.
 */
final readonly class ItemTemplates
{
    public function __construct(
        private ItemTemplateRows $rows,
        private PageTypeRepository $pageTypes,
        private PageContentRows $pageContents,
        private PageRows $pages,
        private PageFields $fields,
        private ActivityLog $activityLog,
        private CachePurger $httpCache,
    ) {
    }

    /** Null when the item follows none, or one the site no longer has. */
    public function of(CatalogueItemType $type, int $id): ?PageTypeDetails
    {
        $code = $this->rows->pageTypeOf($type->value, $id);

        return null === $code || !$this->pageTypes->exists($code) ? null : $this->pageTypes->details($code);
    }

    /**
     * The templates that apply to this type of item, and the one the item follows even when it no longer does.
     *
     * @return array<string, PageTypeDetails> by code
     */
    public function offeredTo(CatalogueItemType $type, int $id): array
    {
        $followed = $this->of($type, $id)?->code;

        return array_filter(
            $this->pageTypes->allDetails(),
            static fn (PageTypeDetails $details): bool => $details->appliesToItems($type) || $details->code === $followed,
        );
    }

    /**
     * @throws \InvalidArgumentException when the template is not one this item is offered
     */
    public function follow(CatalogueItemType $type, int $id, string $code): void
    {
        if (!isset($this->offeredTo($type, $id)[$code])) {
            throw new \InvalidArgumentException(\sprintf('The page template "%s" is not offered to the %s #%d.', $code, $type->value, $id));
        }

        if ($this->rows->pageTypeOf($type->value, $id) === $code) {
            return;
        }

        $this->rows->assign($type->value, $id, $code);
        // The values online are read through the template: its pages print others from now on.
        $this->httpCache->purge([$type->cacheKey($id)]);
        $this->activityLog->record('UPDATE', $id, \sprintf('The %s #%d follows the page template "%s"', $type->value, $id, $code));
    }

    public function leave(CatalogueItemType $type, int $id): void
    {
        if (null === $this->rows->pageTypeOf($type->value, $id)) {
            return;
        }

        $this->rows->removeOfItem($type->value, $id);
        $this->httpCache->purge([$type->cacheKey($id)]);
        $this->activityLog->record('UPDATE', $id, \sprintf('The %s #%d follows no page template any more', $type->value, $id));
    }

    public function hasModel(PageTypeDetails $template): bool
    {
        return null !== $this->pageTypes->modelOf($template->code);
    }

    /** The sections of the model of the template in this language, with the values of its fields; null when it has no section there. */
    public function modelDraft(PageTypeDetails $template, string $locale): ?ModelDraft
    {
        $model = $this->pageTypes->modelOf($template->code);
        $content = null === $model ? null : $this->pageContents->find($model->id, $locale);
        $document = Document::fromJson($content?->draftDocument);

        if (null === $model || null === $document || $document->isEmpty()) {
            return null;
        }

        return new ModelDraft($document, $content?->draftProvenance, $this->fields->valuesFrom($model, $this->pages->textsIn($model->id, $locale)));
    }
}

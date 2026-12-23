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

use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Editing\TranslationFreshness;
use OpenStudio\CmsBundle\Content\Kind\ContentKinds;
use OpenStudio\CmsBundle\Content\Site\SiteComponentPermission;
use OpenStudio\CmsBundle\Generation\GenerationTargets;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageContentTargets;
use OpenStudio\CmsBundle\Page\Admin\PageFilters;
use OpenStudio\CmsBundle\Page\Admin\PageOnlineMessage;
use OpenStudio\CmsBundle\Page\Field\PageFields;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Preview\PreviewLink;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The page of the content screen, from its id: the resolver of a host without a catalogue, and the one the Thelia
 * adapter hands the pages to.
 */
final readonly class PageTargetResolver implements ContentTargetResolver
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        private AdminControllerSupport $support,
        private Languages $languages,
        private CmsPageAdminRepository $pages,
        private CmsPageWriter $pageWriter,
        private ContentWriter $writer,
        private PageContentTargets $contentTargets,
        private GenerationTargets $generationTargets,
        private PreviewLink $previewLinks,
        private TranslationSources $translationSources,
        private TranslationFreshness $freshness,
        private PageTypeRepository $pageTypes,
        private SiteComponentPermission $componentPermission,
        private PageOnlineMessage $onlineMessage,
        private ContentKinds $kinds,
        private PageRows $rows,
        private PageFields $fields,
    ) {
    }

    public function resolve(Request $request, int $id, ?string $type = null): ContentScreenTarget
    {
        // A host without a catalogue has no item of any type.
        return null === $type ? $this->page($request, $id) : throw new NotFoundHttpException();
    }

    /**
     * The page is looked up before the language: resolving the language writes
     * it in the session on Thelia, which a page that does not exist must not do.
     *
     * @throws NotFoundHttpException when the page does not exist
     */
    public function page(Request $request, int $id): PageScreenTarget
    {
        // `findLive()` answers none for a hidden content whose kind no active module declares.
        $page = $this->pages->findLive($id) ?? throw new NotFoundHttpException();

        return new PageScreenTarget(
            $page,
            $this->languages->edited($request),
            $this->urls,
            $this->support,
            $this->pages,
            $this->pageWriter,
            $this->writer,
            $this->contentTargets,
            $this->generationTargets,
            $this->previewLinks,
            $this->translationSources,
            $this->freshness,
            $this->pageTypes,
            $this->componentPermission,
            $this->onlineMessage,
            $this->kinds,
            $this->rows,
            $this->fields,
            PageFilters::returnQuery($request),
        );
    }
}

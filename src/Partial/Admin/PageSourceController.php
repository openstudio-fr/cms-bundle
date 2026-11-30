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

namespace OpenStudio\CmsBundle\Partial\Admin;

use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Partial\Catalogue\PickablePages;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The pages of the CMS, searched for the pickers (the page a list of pages is set under, the parent of a page, the
 * target of a menu entry, the page of a setting or of a form): a site holds hundreds of them. `?except=` leaves out a
 * page and the pages under it, which cannot become its parent. Answers as every searched source does (`SourceAnswers`).
 *
 * Under `/admin/cms`, so the guard of the module checks the administrator.
 */
final readonly class PageSourceController
{
    public function __construct(
        private PickablePages $pages,
        private CmsPageAdminRepository $pageTree,
        private SourceAnswers $answers,
    ) {
    }

    #[Route('/admin/cms/partials/sources/pages', name: 'admin.cms.partials.sources.pages', methods: ['GET'])]
    public function pages(Request $request): Response
    {
        $except = $request->query->getInt('except');
        // Read once, and only for a search: `?id=` names the page held,
        // whatever its place.
        $branch = null;
        $leftOut = function () use ($except, &$branch): array {
            return $branch ??= $except > 0 ? [$except, ...array_values($this->pageTree->descendantIds($except))] : [];
        };

        return $this->answers->answer(
            $request,
            $this->pages->find(...),
            fn (string $text, string $locale): array => $this->pages->search($text, $locale, $leftOut()),
            fn (string $text, string $locale): int => $this->pages->total($text, $locale, $leftOut()),
        );
    }
}

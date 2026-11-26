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

namespace TheliaCMS\Seo;

use OpenStudio\CmsBundle\Address\PublicPageUrls;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\HostValues;
use SEOne\Service\SeoDefaultModels\SeoElementInterface;
use SEOne\Service\SeoDefaultModels\SEOneMicroDataTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Thelia\Domain\Localization\Service\LangService;
use TheliaCMS\TheliaCMS;

/**
 * Teaches SEOne about the `cmspage` view.
 *
 * Registered from TheliaCMS::configureServices() only when SEOne is installed:
 * the class implements one of its interfaces, so autodiscovery would fatal on a
 * site running without it.
 */
readonly class CmsPageSeoElement implements SeoElementInterface
{
    use SEOneMicroDataTrait;

    public function __construct(
        private HostValues $host,
        private CmsSettings $settings,
        LangService $langService,
        EventDispatcherInterface $eventDispatcher,
        private PublishedPageRepository $publishedPages,
        private PublicPageUrls $urls,
        private PageRows $pageRows,
    ) {
        $this->setDependencies(langService: $langService, dispatcher: $eventDispatcher);
    }

    public function supports(string $view): bool
    {
        return $view === $this->getView();
    }

    public function getIdentifier(): string
    {
        return TheliaCMS::PAGE_VIEW.'_id';
    }

    public function getView(): string
    {
        return TheliaCMS::PAGE_VIEW;
    }

    public function getPriority(): int
    {
        return 0;
    }

    public function getSeoPageTitle($id): string
    {
        $texts = $this->findLocalizedPage($id)['texts'] ?? null;

        return $this->firstNonEmpty(
            $texts?->metaTitle,
            $texts?->title,
            $this->host->siteName(),
        );
    }

    public function getSeoPageDesc($id): string
    {
        $texts = $this->findLocalizedPage($id)['texts'] ?? null;

        return $this->firstNonEmpty(
            $texts?->metaDescription,
            $this->host->siteDescription(),
        );
    }

    public function getSeoPageH1($id, string $type): string
    {
        $texts = $this->findLocalizedPage($id)['texts'] ?? null;

        return $this->firstNonEmpty($texts?->title, $this->host->siteName());
    }

    public function getSeoMicroData($id, string $type, array $params = []): string
    {
        $found = $this->findLocalizedPage($id);

        // Nothing to describe, and nothing handed on: SEOne builds its event
        // with whatever it is given and its constructor refuses null, so an
        // unknown page id would turn the 404 page into a 500.
        if (null === $found) {
            return '';
        }

        return $this->getScriptsTag([
            '@context' => 'https://schema.org/',
            '@type' => 'WebPage',
            'url' => $this->pageUrl($found['page']),
            'name' => $found['texts']->title,
            'description' => $found['texts']->metaDescription,
        ], $type, $id);
    }

    /**
     * Ancestors first, the page itself last — the CMS tree *is* the breadcrumb.
     *
     * An ancestor a visitor cannot open is left out. A page under a draft
     * parent is a normal situation while a section is being written, and
     * linking to that parent would hand a 404 both to the reader and to the
     * BreadcrumbList a search engine reads.
     *
     * The home page is left out too: SEOne and the themes start every trail at
     * the root of the site, which is where the home page answers. Its own trail
     * is therefore empty.
     */
    public function getSeoBreadcrumb($id): array
    {
        $found = $this->findLocalizedPage($id);

        if (null === $found || $this->isHome($found['page'])) {
            return [];
        }

        $page = $found['page'];
        $breadcrumb = [$this->crumb($found)];
        $ancestor = $this->findLocalizedPage($page->parent);
        // Stops on an ancestor already listed rather than after a fixed number
        // of them: a page nested deeper would lose the top of its own trail.
        $climbed = [$page->id => true];

        while (null !== $ancestor && !isset($climbed[$ancestor['page']->id])) {
            $climbed[$ancestor['page']->id] = true;

            if (!$this->isHome($ancestor['page']) && $this->publishedPages->isReachable($ancestor['page']->id, $this->langService->getLocale())) {
                array_unshift($breadcrumb, $this->crumb($ancestor));
            }

            $ancestor = $this->findLocalizedPage($ancestor['page']->parent);
        }

        return $breadcrumb;
    }

    /**
     * @param array{page: StoredPage, texts: StoredPageTexts} $found
     *
     * @return array{url: string, title: string}
     */
    private function crumb(array $found): array
    {
        return [
            'url' => $this->pageUrl($found['page']),
            'title' => (string) $found['texts']->title,
        ];
    }

    /**
     * The page with its texts in the language of the request.
     *
     * @return array{page: StoredPage, texts: StoredPageTexts}|null
     */
    private function findLocalizedPage(int|string|null $id): ?array
    {
        if (null === $id || '' === $id || 0 === (int) $id) {
            return null;
        }

        $page = $this->pageRows->find((int) $id);

        return null === $page ? null : ['page' => $page, 'texts' => $this->pageRows->textsIn($page->id, $this->langService->getLocale())];
    }

    private function pageUrl(StoredPage $page): string
    {
        // The home page answers on the root only: its own address is a 301 to it.
        return $this->urls->url($page->id, $this->langService->getLocale()) ?? '';
    }

    private function isHome(StoredPage $page): bool
    {
        return $page->id === $this->settings->homePageId();
    }

    private function firstNonEmpty(?string ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            if (null !== $candidate && '' !== trim($candidate)) {
                return $candidate;
            }
        }

        return '';
    }
}

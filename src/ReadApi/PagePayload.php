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

namespace OpenStudio\CmsBundle\ReadApi;

use OpenStudio\CmsBundle\Generation\ProvenanceMarks;
use OpenStudio\CmsBundle\Locale\LanguageAlternates;
use OpenStudio\CmsBundle\Page\CmsPageRenderer;
use OpenStudio\CmsBundle\Page\Document\PageDocumentDelivery;
use OpenStudio\CmsBundle\Page\Document\PageDocumentLink;
use OpenStudio\CmsBundle\Page\Head\PageHead;
use OpenStudio\CmsBundle\Page\Head\PageHeadNormalizer;
use OpenStudio\CmsBundle\Page\PublishedPage;
use OpenStudio\CmsBundle\Settings\SiteStylesheets;
use OpenStudio\CmsBundle\Twig\AiLabelExtension;
use OpenStudio\CmsBundle\Twig\CmsExtension;

/**
 * What the read API says of a page: its own values, its document with the live blocks drawn, the stylesheets,
 * the head and the switcher. Arrays only, whichever host serves them.
 *
 * Every value comes from the service the Twig functions of the fallback template call (the fields and the
 * documents of `CmsExtension`, the mark of `ProvenanceMarks`, the label of `AiLabelExtension`, the stylesheets of
 * `SiteStylesheets`, the head of `PageHeads`): no rule is written twice.
 *
 * The switcher reads the page being served on the current request (`LanguageAlternates`): the host sets it first.
 */
final readonly class PagePayload
{
    public function __construct(
        private CmsPageRenderer $renderer,
        private CmsExtension $functions,
        private AiLabelExtension $labels,
        private ProvenanceMarks $marks,
        private SiteStylesheets $stylesheets,
        private PageHeadNormalizer $heads,
        private LanguageAlternates $alternates,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function of(PublishedPage $page, PageHead $head, int $status = 200, bool $standIn = false): array
    {
        $drawn = $this->renderer->withBlocksDrawn($page);

        return [
            'status' => $status,
            'locale' => $page->locale,
            'page' => [
                'id' => $page->id,
                'type' => $page->pageType,
                'title' => $page->title,
                'chapo' => $page->chapo,
                'titleBand' => $page->titleBand,
                'fields' => array_map(
                    static fn (array $field): array => ['code' => $field['code'], 'label' => $field['label'], 'text' => $field['text']],
                    $this->functions->pageFields($page),
                ),
                'documents' => array_map(
                    static fn (PageDocumentLink $document): array => [
                        'title' => $document->title,
                        'url' => $document->url,
                        'size' => $document->size,
                        'mime' => PageDocumentDelivery::contentType($document->extension) ?? 'application/octet-stream',
                    ],
                    $this->functions->pageDocuments($page, $page->locale),
                ),
                'provenance' => $this->provenance($page->provenance),
                'aiLabel' => $this->labels->label($page->provenance, $page->locale),
            ],
            'html' => $drawn->html,
            'stylesheets' => $this->stylesheets->hrefs(),
            'head' => $this->heads->normalize($head),
            'alternates' => $this->alternates->all(),
            'standIn' => $standIn,
        ];
    }

    /**
     * The attributes of the mark as the template prints them, by name; null when the stored text is no valid mark.
     *
     * @return array<string, string>|null
     */
    private function provenance(?string $stored): ?array
    {
        $attributes = $this->marks->attributes($stored);

        if ('' === $attributes || 0 === preg_match_all('/([a-z-]+)="([^"]*)"/', $attributes, $found, \PREG_SET_ORDER)) {
            return null;
        }

        $mark = [];

        foreach ($found as [, $name, $value]) {
            $mark[$name] = html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5);
        }

        return $mark;
    }
}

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

namespace OpenStudio\CmsBundle\ImportExport\Step;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\DocumentValidator;
use OpenStudio\CmsBundle\Content\InvalidDocumentException;
use OpenStudio\CmsBundle\Content\Pipeline\PublishedContentSanitizer;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\ImportExport\DocumentMedia;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\MediaReferences;
use OpenStudio\CmsBundle\Locale\TranslatableText;

/**
 * The markup and the documents of a file, checked as the site checks its own.
 */
final readonly class ImportedContent
{
    public function __construct(
        private MediaReferences $media,
        private PublishedContentSanitizer $sanitizer,
        private DocumentValidator $documentValidator,
        private SectionCatalog $catalog,
        private DocumentMedia $documentMedia,
    ) {
    }

    /**
     * Markup of the file, filtered as a publication filters it: the draft is
     * shown by the preview, the published version by the front, and both
     * would otherwise carry whatever the file was edited to hold.
     *
     * @param array<int, int>  $mediaMap
     * @param TranslatableText $where    what the markup is of, which starts the sentences of the report
     */
    public function html(mixed $html, array $mediaMap, ImportOptions $options, ImportReport $report, TranslatableText $where): ?string
    {
        if (!\is_string($html)) {
            return null;
        }

        $remapped = (string) $this->media->remap($html, $mediaMap);
        $filtered = $this->sanitizer->html($remapped, $options->allowCustomCode);

        if ($filtered === $remapped) {
            return $filtered;
        }

        $removedEmbeds = $this->sanitizer->customCodeCount($remapped) - $this->sanitizer->customCodeCount($filtered);

        if ($removedEmbeds > 0) {
            $report->warn('%s was filtered: it held markup a page may not publish, among which %d element(s) of custom code, which an import keeps only when it is allowed custom code.', $where, $removedEmbeds);
        } else {
            $report->warn('%s was filtered: it held markup a page may not publish.', $where);
        }

        return $filtered;
    }

    /**
     * A document of the file, checked as the content screen checks the one it
     * saves. The sections of a component of the site that neither the file
     * nor this site has are kept as they are, and said so: the document is
     * saved again once the component is made here. A document the screen
     * would refuse otherwise is left out, and the content keeps only its
     * filtered markup.
     *
     * An image or a video a section holds by its id is the one of this site.
     * One this site does not have is emptied, even where the component asks
     * for one: the page keeps its document, and the editor chooses another.
     *
     * @param array<int, int>  $mediaMap
     * @param TranslatableText $where    what the document is of, which starts the sentences of the report
     */
    public function document(mixed $json, array $mediaMap, ImportReport $report, TranslatableText $where): ?string
    {
        if (!\is_string($json)) {
            return null;
        }

        try {
            $document = Document::fromJson($json);

            if (null === $document) {
                return null;
            }

            $known = array_values(array_filter($document->sections, $this->isKnownOrNotOfTheSite(...)));

            if (\count($known) < \count($document->sections)) {
                // The sections of the missing component have no schema to be
                // read against here; every other one is checked all the same.
                $checked = $this->documentValidator->validate(new Document($known))->sections;
                $document = new Document(array_map(
                    function (Section $section) use (&$checked): Section {
                        return $this->isKnownOrNotOfTheSite($section) ? (array_shift($checked) ?? $section) : $section;
                    },
                    $document->sections,
                ));
            } else {
                $document = $this->documentValidator->validate($document);
            }
        } catch (InvalidDocumentException $exception) {
            $report->warn('%s was imported without its document, which this site does not accept: %s', $where, TranslatableText::sentences($exception->texts));

            return null;
        }

        // The ids first: once checked, a prop holds the one of the file, even written as an address.
        [$remapped, $missing] = $this->documentMedia->remap($document, $mediaMap);

        if ([] !== $missing) {
            $report->warn('%s shows %d image(s) or video(s) this site does not have: they were taken out of its sections, and others are to be chosen on the content screen.', $where, \count($missing));
        }

        return $this->media->remap($remapped->toJson(), $mediaMap);
    }

    private function isKnownOrNotOfTheSite(Section $section): bool
    {
        return !str_starts_with($section->component, SiteComponent::PREFIX) || null !== $this->catalog->find($section->component);
    }
}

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

namespace TheliaCMS\Content\Site;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemDocuments;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Page\Storage\PageContentDocuments;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use TheliaCMS\Content\InvalidDocumentException;
use TheliaCMS\Content\PropSchema;

/**
 * The pages, and the documents of the catalogue items, that hold a component
 * of the site, and what a new version of it would do to them.
 *
 * A page stores the props of its sections; a version of the component that
 * no longer takes them (a prop removed, retyped, made required) leaves the
 * page with a document the catalogue refuses. Such a version is not kept:
 * every section it would break is named, draft and published, in every
 * language, so the editor — or the model — knows what to keep.
 */
final readonly class SiteComponentUsage
{
    public function __construct(
        private ItemContentRows $itemContents,
        private PageReportRows $pages,
        private PageRows $pageRows,
    ) {
    }

    /** How many breakages are named; the rest is counted. */
    private const int NAMED = 15;

    /**
     * @return list<string> one sentence per section the version would break, none when it breaks nothing
     */
    public function breakages(SiteComponent $component, PropSchema $schema): array
    {
        $name = $component->name();
        $broken = [];

        foreach ($this->contents($name) as $content) {
            foreach (['draft' => $content->draftDocument, 'published' => $content->publishedDocument] as $state => $json) {
                foreach (self::sectionsOf((string) $json, $name) as $id => $props) {
                    try {
                        $schema->normalize($props);
                    } catch (InvalidDocumentException $exception) {
                        $broken[] = [$content, $state, $id, implode(' ', $exception->problems)];
                    }
                }
            }
        }

        $titles = $this->titlesOf(array_map(static fn (array $one): PageContentDocuments => $one[0], $broken));
        $breakages = [];

        foreach ($broken as [$content, $state, $id, $problems]) {
            $breakages[] = \sprintf(
                'The page "%s" (#%d, %s, %s) holds the section "%s", which this version refuses: %s',
                $titles[$content->locale][$content->pageId] ?? '',
                $content->pageId,
                $content->locale,
                $state,
                $id,
                $problems,
            );
        }

        // The document of a catalogue item breaks the same way.
        foreach ($this->itemContents($name) as $content) {
            foreach (['draft' => $content->draftDocument, 'published' => $content->publishedDocument] as $state => $json) {
                foreach (self::sectionsOf((string) $json, $name) as $id => $props) {
                    try {
                        $schema->normalize($props);
                    } catch (InvalidDocumentException $exception) {
                        $breakages[] = \sprintf(
                            'The %s #%d (%s, %s) holds the section "%s", which this version refuses: %s',
                            $content->itemType,
                            $content->itemId,
                            $content->locale,
                            $state,
                            $id,
                            implode(' ', $exception->problems),
                        );
                    }
                }
            }
        }

        if (\count($breakages) > self::NAMED) {
            $more = \count($breakages) - self::NAMED;
            $breakages = \array_slice($breakages, 0, self::NAMED);
            $breakages[] = \sprintf('And %d more section(s).', $more);
        }

        return $breakages;
    }

    /**
     * The pages and languages whose draft holds the component: the drafts to
     * render again once a new version is kept.
     *
     * @return list<array{pageId: int, locale: string}>
     */
    public function drafts(string $name): array
    {
        $drafts = [];

        foreach ($this->contents($name) as $content) {
            if ([] !== self::sectionsOf((string) $content->draftDocument, $name)) {
                $drafts[] = ['pageId' => $content->pageId, 'locale' => $content->locale];
            }
        }

        return $drafts;
    }

    /**
     * The contents of the pages out of the bin that may name the component:
     * narrowed by the database on the name, then read section by section.
     *
     * @return list<PageContentDocuments>
     */
    private function contents(string $name): array
    {
        return $this->pages->documentsHolding(json_encode($name, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
    }

    /**
     * The documents of the catalogue items that may name the component.
     *
     * @return list<ItemDocuments>
     */
    private function itemContents(string $name): array
    {
        $needle = json_encode($name, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);

        return $this->itemContents->documentsHolding($needle);
    }

    /**
     * The props of the sections of a stored document that use the component,
     * by section id; read from the JSON, so a document the catalogue would
     * refuse still says what it holds.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function sectionsOf(string $json, string $name): array
    {
        $decoded = '' === $json ? null : json_decode($json, true);
        $sections = [];

        foreach (\is_array($decoded) && \is_array($decoded['sections'] ?? null) ? $decoded['sections'] : [] as $rank => $section) {
            if (\is_array($section) && $name === ($section['component'] ?? null)) {
                $sections[\is_string($section['id'] ?? null) ? $section['id'] : (string) $rank] = \is_array($section['props'] ?? null) ? $section['props'] : [];
            }
        }

        return $sections;
    }

    /**
     * The title of each page in the language of the content that names it, one read per language.
     *
     * @param list<PageContentDocuments> $contents
     *
     * @return array<string, array<int, string|null>> by locale, then page
     */
    private function titlesOf(array $contents): array
    {
        $ids = [];

        foreach ($contents as $content) {
            $ids[$content->locale][$content->pageId] = $content->pageId;
        }

        $titles = [];

        foreach ($ids as $locale => $pageIds) {
            $titles[$locale] = $this->pageRows->titlesIn(array_values($pageIds), (string) $locale);
        }

        return $titles;
    }
}

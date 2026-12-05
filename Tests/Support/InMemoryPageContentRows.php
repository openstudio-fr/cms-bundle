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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\StaleDraftException;
use OpenStudio\CmsBundle\Page\Storage\ImportedPageContent;
use OpenStudio\CmsBundle\Page\Storage\NewPageContent;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The content of the pages in memory, over the pages of InMemoryPageRows (the header zone is told from them). A row
 * is put in by column name, as a table takes it, with the defaults of the table for the columns left out.
 */
final class InMemoryPageContentRows implements PageContentRows
{
    /** @var array<int, array<string, StoredPageContent>> by page, by locale */
    private array $contents = [];

    private int $lastId = 0;

    public function __construct(
        private readonly InMemoryPageRows $pages,
    ) {
        $pages->readContentsFrom($this);
    }

    /**
     * @param array<string, int|string|null> $columns
     */
    public function store(int $pageId, string $locale, array $columns, ?int $id = null): void
    {
        $this->contents[$pageId][$locale] = new StoredPageContent(
            $id ?? ++$this->lastId,
            $pageId,
            $locale,
            self::text($columns['draft_document'] ?? null),
            self::text($columns['draft_html'] ?? null),
            self::text($columns['published_document'] ?? null),
            self::text($columns['published_html'] ?? null),
            self::date($columns['published_at'] ?? null),
            isset($columns['draft_updated_by']) ? (int) $columns['draft_updated_by'] : null,
            (int) ($columns['draft_version'] ?? 0),
            self::text($columns['draft_provenance'] ?? null),
            self::text($columns['published_provenance'] ?? null),
            self::text($columns['translated_from'] ?? null),
            self::text($columns['source_fingerprint'] ?? null),
            self::date($columns['created_at'] ?? null),
            self::date($columns['updated_at'] ?? null),
        );
    }

    /**
     * Every row, by page then language.
     *
     * @return list<StoredPageContent>
     */
    public function all(): array
    {
        $rows = [];

        foreach ($this->contents as $byLocale) {
            foreach ($byLocale as $row) {
                $rows[] = $row;
            }
        }

        usort($rows, static fn (StoredPageContent $one, StoredPageContent $other): int => $one->pageId <=> $other->pageId ?: GeneralCollation::compare($one->locale, $other->locale));

        return $rows;
    }

    public function find(int $pageId, string $locale): ?StoredPageContent
    {
        return $this->contents[$pageId][$locale] ?? null;
    }

    public function isPublished(int $pageId, string $locale): bool
    {
        return $this->find($pageId, $locale)?->isPublished() ?? false;
    }

    public function publishedAmong(array $pageIds, string $locale): array
    {
        $published = array_filter(
            array_unique($pageIds),
            fn (int $id): bool => null !== ($this->contents[$id][$locale] ?? null)?->publishedAt,
        );
        sort($published);

        return $published;
    }

    public function publishedLocales(int $pageId): array
    {
        $locales = [];

        foreach ($this->contents[$pageId] ?? [] as $locale => $content) {
            if (null !== $content->publishedAt) {
                $locales[] = $locale;
            }
        }

        sort($locales);

        return $locales;
    }

    public function publishedHtmlOfKind(string $locale, int $model, string $kind): ?string
    {
        foreach ($this->pages->all() as $id => $page) {
            if ($page->model !== $model || $page->contentKind !== $kind || null !== $page->deletedAt) {
                continue;
            }

            $content = $this->find($id, $locale);

            if (null !== $content?->publishedAt) {
                return $content->publishedHtml;
            }
        }

        return null;
    }

    public function locales(int $pageId): array
    {
        return $this->localesOf($pageId, static fn (): bool => true, []);
    }

    public function localesWithDraft(int $pageId, array $wanted): array
    {
        return $this->localesOf($pageId, static fn (StoredPageContent $content): bool => null !== $content->draftDocument, $wanted);
    }

    public function localesWithPublishedDocument(int $pageId, array $wanted): array
    {
        return $this->localesOf($pageId, static fn (StoredPageContent $content): bool => null !== $content->publishedDocument, $wanted);
    }

    public function ensure(int $pageId, string $locale): void
    {
        if (null === $this->find($pageId, $locale)) {
            $this->create(new NewPageContent($pageId, $locale));
        }
    }

    public function create(NewPageContent $content): void
    {
        $this->assertPageExists($content->pageId);

        if (null !== $this->find($content->pageId, $content->locale)) {
            throw new \RuntimeException('The page holds a row in this language already.');
        }

        $now = StoredTime::now();
        $this->store($content->pageId, $content->locale, [
            'draft_document' => $content->draftDocument,
            'draft_html' => $content->draftHtml,
            'draft_provenance' => $content->draftProvenance,
            'draft_updated_by' => $content->draftUpdatedBy,
            'translated_from' => $content->translatedFrom,
            'source_fingerprint' => $content->sourceFingerprint,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function claimDraft(int $pageId, string $locale, ?int $readVersion): int
    {
        $content = $this->find($pageId, $locale);
        $version = $content->draftVersion ?? 0;

        if (null !== $readVersion && $readVersion !== $version) {
            throw new StaleDraftException($readVersion, $version, $content?->draftUpdatedBy, $content?->updatedAt);
        }

        return $version;
    }

    public function saveDraft(int $pageId, string $locale, string $document, string $html, ?int $updatedBy, ?string $provenance, int $version): void
    {
        $this->change($pageId, $locale, true, [
            'draft_document' => $document,
            'draft_html' => $html,
            'draft_updated_by' => $updatedBy,
            'draft_version' => $version,
        ] + (null === $provenance ? [] : ['draft_provenance' => $provenance]), StoredTime::now());
    }

    public function rewriteDraftHtml(int $pageId, string $locale, string $html): void
    {
        $this->change($pageId, $locale, false, ['draft_html' => $html], StoredTime::now());
    }

    public function replaceDraftProvenance(int $pageId, string $locale, ?string $provenance): void
    {
        $held = $this->find($pageId, $locale);

        if (null !== $held && $held->draftProvenance !== $provenance) {
            $this->change($pageId, $locale, false, ['draft_provenance' => $provenance], StoredTime::now());
        }
    }

    public function removeProvenance(int $pageId, string $locale): void
    {
        $held = $this->find($pageId, $locale);

        if (null !== $held && (null !== $held->draftProvenance || null !== $held->publishedProvenance)) {
            $this->change($pageId, $locale, false, ['draft_provenance' => null, 'published_provenance' => null], StoredTime::now());
        }
    }

    public function publish(int $pageId, string $locale, ContentSnapshot $snapshot): void
    {
        $now = StoredTime::now();

        $this->change($pageId, $locale, true, [
            'published_document' => $snapshot->document,
            'published_html' => $snapshot->html,
            'published_provenance' => $snapshot->provenance,
            'published_at' => $now,
        ], $now);
    }

    public function rewritePublishedHtml(int $pageId, string $locale, string $html): void
    {
        $this->change($pageId, $locale, false, ['published_html' => $html], null);
    }

    public function followSource(int $pageId, string $locale, string $sourceLocale, string $fingerprint): void
    {
        $this->change($pageId, $locale, false, ['translated_from' => $sourceLocale, 'source_fingerprint' => $fingerprint], null);
    }

    public function overwrite(int $pageId, string $locale, ImportedPageContent $content): void
    {
        $held = $this->find($pageId, $locale);

        if (null === $held) {
            $this->assertPageExists($pageId);
        }

        $columns = [
            'draft_document' => $content->draftDocument,
            'draft_html' => $content->draftHtml,
            'draft_provenance' => $content->draftProvenance,
            'draft_version' => null === $held ? 0 : $held->draftVersion + 1,
            'published_document' => $content->publishedDocument,
            'published_html' => $content->publishedHtml,
            'published_provenance' => $content->publishedProvenance,
            'published_at' => null === $content->publishedAt ? null : StoredTime::of($content->publishedAt),
            'updated_at' => StoredTime::of($content->updatedAt),
        ];

        if (null === $held) {
            $this->store($pageId, $locale, $columns + ['created_at' => StoredTime::now()]);

            return;
        }

        $this->change($pageId, $locale, false, $columns, StoredTime::of($content->updatedAt));
    }

    public function takeOffline(int $pageId, string $locale): void
    {
        $held = $this->find($pageId, $locale);

        if (null !== $held && (null !== $held->publishedAt || null !== $held->publishedDocument || null !== $held->publishedHtml || null !== $held->publishedProvenance)) {
            $this->change($pageId, $locale, false, ['published_at' => null, 'published_document' => null, 'published_html' => null, 'published_provenance' => null], StoredTime::now());
        }
    }

    /**
     * @param callable(StoredPageContent): bool $keep
     * @param list<string>                      $wanted
     *
     * @return list<string>
     */
    private function localesOf(int $pageId, callable $keep, array $wanted): array
    {
        $locales = [];

        foreach ($this->contents[$pageId] ?? [] as $locale => $content) {
            if ($keep($content) && ([] === $wanted || \in_array($locale, $wanted, true))) {
                $locales[$content->id] = $locale;
            }
        }

        ksort($locales);

        return array_values($locales);
    }

    /**
     * Writes the columns given over the row of the page and language, created when it is missing and `$creates`;
     * `$now` moves `updated_at` when it is not null.
     *
     * @param array<string, int|string|null> $columns
     */
    private function change(int $pageId, string $locale, bool $creates, array $columns, ?string $now): void
    {
        $held = $this->find($pageId, $locale);

        if (null === $held) {
            if (!$creates) {
                return;
            }

            $this->assertPageExists($pageId);
            $this->store($pageId, $locale, $columns + ['created_at' => $now, 'updated_at' => $now]);

            return;
        }

        $this->store($pageId, $locale, $columns + [
            'draft_document' => $held->draftDocument,
            'draft_html' => $held->draftHtml,
            'published_document' => $held->publishedDocument,
            'published_html' => $held->publishedHtml,
            'published_at' => $held->publishedAt?->format(StoredTime::FORMAT),
            'draft_updated_by' => $held->draftUpdatedBy,
            'draft_version' => $held->draftVersion,
            'draft_provenance' => $held->draftProvenance,
            'published_provenance' => $held->publishedProvenance,
            'translated_from' => $held->translatedFrom,
            'source_fingerprint' => $held->sourceFingerprint,
            'created_at' => $held->createdAt?->format(StoredTime::FORMAT),
            'updated_at' => $now ?? $held->updatedAt?->format(StoredTime::FORMAT),
        ], $held->id);
    }

    private function assertPageExists(int $pageId): void
    {
        if (null === $this->pages->find($pageId)) {
            throw new \RuntimeException(\sprintf('The page #%d does not exist.', $pageId));
        }
    }

    private static function text(int|string|null $value): ?string
    {
        return null === $value ? null : (string) $value;
    }

    private static function date(int|string|null $value): ?\DateTimeImmutable
    {
        return null === $value ? null : StoredTime::read((string) $value);
    }
}

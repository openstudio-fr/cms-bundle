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

namespace TheliaCMS\Tests\Support;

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
    public function store(int $pageId, string $locale, array $columns): void
    {
        $this->contents[$pageId][$locale] = new StoredPageContent(
            ++$this->lastId,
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

    public function find(int $pageId, string $locale): ?StoredPageContent
    {
        return $this->contents[$pageId][$locale] ?? null;
    }

    public function isPublished(int $pageId, string $locale): bool
    {
        return $this->find($pageId, $locale)?->isPublished() ?? false;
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

    private static function text(int|string|null $value): ?string
    {
        return null === $value ? null : (string) $value;
    }

    private static function date(int|string|null $value): ?\DateTimeImmutable
    {
        return null === $value ? null : StoredTime::read((string) $value);
    }
}

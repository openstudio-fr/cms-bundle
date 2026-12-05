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

use OpenStudio\CmsBundle\Catalogue\Storage\ImportedItemContent;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemDocuments;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemContent;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\StaleDraftException;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The documents of the catalogue items in memory, for the unit tests of the code that reads or writes them: it
 * holds to ItemContentRowsContract as the Thelia adapter does.
 */
final class InMemoryItemContentRows implements ItemContentRows
{
    private int $last = 0;

    /** @var array<int, array<string, mixed>> */
    private array $rows = [];

    /**
     * @return array{created: string, updated: string, published: string|null}|null
     */
    public function dates(ContentKey $key): ?array
    {
        $id = $this->idOf($key);

        return null === $id ? null : ['created' => $this->rows[$id]['created'], 'updated' => $this->rows[$id]['updated'], 'published' => $this->rows[$id]['publishedAt']];
    }

    public function count(string $itemType, int $itemId): int
    {
        return \count(array_filter($this->rows, static fn (array $row): bool => $row['type'] === $itemType && $row['item'] === $itemId));
    }

    public function find(ContentKey $key): ?StoredItemContent
    {
        $id = $this->idOf($key);

        return null === $id ? null : $this->stored($id);
    }

    public function draftsByLocale(string $itemType, int $itemId): array
    {
        $drafts = [];

        foreach ($this->rows as $row) {
            if ($row['type'] === $itemType && $row['item'] === $itemId) {
                $drafts[$row['locale']] = $row['draftDocument'];
            }
        }

        return $drafts;
    }

    public function held(string $itemType, int $itemId): bool
    {
        return $this->count($itemType, $itemId) > 0;
    }

    public function all(): array
    {
        return array_map($this->stored(...), $this->sorted(array_keys($this->rows)));
    }

    public function documents(): array
    {
        return $this->documentsOf(array_keys($this->rows));
    }

    public function documentsHolding(string $text): array
    {
        return $this->documentsOf(array_keys(array_filter(
            $this->rows,
            static fn (array $row): bool => str_contains((string) $row['draftDocument'], $text) || str_contains((string) $row['publishedDocument'], $text),
        )));
    }

    public function withPublishedDocument(array $locales): array
    {
        $ids = array_keys(array_filter(
            $this->rows,
            static fn (array $row): bool => null !== $row['publishedDocument'] && ([] === $locales || \in_array($row['locale'], $locales, true)),
        ));

        return array_map(fn (int $id): ContentKey => new ContentKey($this->rows[$id]['type'], $this->rows[$id]['item'], $this->rows[$id]['locale']), $this->sorted($ids));
    }

    public function claimDraft(?int $rowId, ?int $readVersion): int
    {
        $row = null === $rowId ? null : ($this->rows[$rowId] ?? null);
        $version = null === $row ? 0 : $row['draftVersion'];

        if (null !== $readVersion && $readVersion !== $version) {
            throw new StaleDraftException($readVersion, $version, $row['draftUpdatedBy'] ?? null, null === $row ? null : StoredTime::read($row['updated']));
        }

        return $version;
    }

    public function saveDraft(ContentKey $key, string $document, string $html, ?int $updatedBy, ?string $provenance, int $version): void
    {
        $id = $this->idOf($key) ?? $this->insert($key);
        $this->rows[$id]['draftDocument'] = $document;
        $this->rows[$id]['draftHtml'] = $html;
        $this->rows[$id]['draftUpdatedBy'] = $updatedBy;
        $this->rows[$id]['draftVersion'] = $version;

        if (null !== $provenance) {
            $this->rows[$id]['draftProvenance'] = $provenance;
        }

        $this->rows[$id]['updated'] = StoredTime::now();
    }

    public function replaceDraftProvenance(ContentKey $key, ?string $provenance): void
    {
        $id = $this->idOf($key);

        if (null !== $id && $this->rows[$id]['draftProvenance'] !== $provenance) {
            $this->rows[$id]['draftProvenance'] = $provenance;
            $this->rows[$id]['updated'] = StoredTime::now();
        }
    }

    public function publish(ContentKey $key, ContentSnapshot $snapshot): void
    {
        $now = StoredTime::now();
        $id = $this->idOf($key) ?? $this->insert($key);
        $this->rows[$id]['publishedDocument'] = $snapshot->document;
        $this->rows[$id]['publishedHtml'] = $snapshot->html;
        $this->rows[$id]['publishedProvenance'] = $snapshot->provenance;
        $this->rows[$id]['publishedAt'] = $now;
        $this->rows[$id]['updated'] = $now;
    }

    public function rewritePublishedHtml(ContentKey $key, string $html): void
    {
        $id = $this->idOf($key);

        if (null !== $id) {
            $this->rows[$id]['publishedHtml'] = $html;
        }
    }

    public function followSource(ContentKey $key, string $locale, string $fingerprint): void
    {
        $id = $this->idOf($key);

        if (null !== $id) {
            $this->rows[$id]['translatedFrom'] = $locale;
            $this->rows[$id]['sourceFingerprint'] = $fingerprint;
        }
    }

    public function takeOffline(ContentKey $key): void
    {
        $id = $this->idOf($key);

        if (null === $id || null === $this->rows[$id]['publishedAt'] && null === $this->rows[$id]['publishedDocument'] && null === $this->rows[$id]['publishedHtml'] && null === $this->rows[$id]['publishedProvenance']) {
            return;
        }

        $this->rows[$id]['publishedAt'] = null;
        $this->rows[$id]['publishedDocument'] = null;
        $this->rows[$id]['publishedHtml'] = null;
        $this->rows[$id]['publishedProvenance'] = null;
        $this->rows[$id]['updated'] = StoredTime::now();
    }

    public function overwrite(ContentKey $key, ImportedItemContent $content): void
    {
        $id = $this->idOf($key);
        $version = null === $id ? 0 : $this->rows[$id]['draftVersion'] + 1;
        $id ??= $this->insert($key);
        $this->rows[$id]['draftDocument'] = $content->draftDocument;
        $this->rows[$id]['draftHtml'] = $content->draftHtml;
        $this->rows[$id]['draftProvenance'] = $content->draftProvenance;
        $this->rows[$id]['draftVersion'] = $version;
        $this->rows[$id]['publishedDocument'] = $content->publishedDocument;
        $this->rows[$id]['publishedHtml'] = $content->publishedHtml;
        $this->rows[$id]['publishedProvenance'] = $content->publishedProvenance;
        $this->rows[$id]['publishedAt'] = null === $content->publishedAt ? null : StoredTime::of($content->publishedAt);
        $this->rows[$id]['updated'] = StoredTime::of($content->updatedAt);
    }

    public function removeOfItem(string $itemType, int $itemId): void
    {
        $this->rows = array_filter($this->rows, static fn (array $row): bool => $row['type'] !== $itemType || $row['item'] !== $itemId);
    }

    private function idOf(ContentKey $key): ?int
    {
        foreach ($this->rows as $id => $row) {
            if ($row['type'] === $key->kind && $row['item'] === $key->id && $row['locale'] === $key->locale) {
                return $id;
            }
        }

        return null;
    }

    private function insert(ContentKey $key): int
    {
        $now = StoredTime::now();
        $this->rows[++$this->last] = [
            'type' => $key->kind, 'item' => $key->id, 'locale' => $key->locale,
            'draftDocument' => null, 'draftHtml' => null, 'draftProvenance' => null, 'draftUpdatedBy' => null, 'draftVersion' => 0,
            'publishedDocument' => null, 'publishedHtml' => null, 'publishedProvenance' => null, 'publishedAt' => null,
            'translatedFrom' => null, 'sourceFingerprint' => null, 'created' => $now, 'updated' => $now,
        ];

        return $this->last;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function sorted(array $ids): array
    {
        usort($ids, fn (int $a, int $b): int => [$this->rows[$a]['type'], $this->rows[$a]['item'], $this->rows[$a]['locale']] <=> [$this->rows[$b]['type'], $this->rows[$b]['item'], $this->rows[$b]['locale']]);

        return $ids;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<ItemDocuments>
     */
    private function documentsOf(array $ids): array
    {
        return array_map(
            fn (int $id): ItemDocuments => new ItemDocuments($this->rows[$id]['type'], $this->rows[$id]['item'], $this->rows[$id]['locale'], $this->rows[$id]['draftDocument'], $this->rows[$id]['publishedDocument']),
            $this->sorted($ids),
        );
    }

    private function stored(int $id): StoredItemContent
    {
        $row = $this->rows[$id];

        return new StoredItemContent(
            $id,
            $row['type'],
            $row['item'],
            $row['locale'],
            $row['draftDocument'],
            $row['draftHtml'],
            $row['draftProvenance'],
            $row['draftUpdatedBy'],
            $row['draftVersion'],
            $row['publishedDocument'],
            $row['publishedHtml'],
            $row['publishedProvenance'],
            null === $row['publishedAt'] ? null : StoredTime::read($row['publishedAt']),
            $row['translatedFrom'],
            $row['sourceFingerprint'],
            StoredTime::read($row['created']),
            StoredTime::read($row['updated']),
        );
    }
}

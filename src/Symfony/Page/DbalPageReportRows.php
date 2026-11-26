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

namespace OpenStudio\CmsBundle\Symfony\Page;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Storage\ChangedPage;
use OpenStudio\CmsBundle\Page\Storage\PageContentDocuments;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Page\Storage\PageReportSql;
use OpenStudio\CmsBundle\Page\Storage\PublishedPageHtml;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;
use OpenStudio\CmsBundle\Page\Storage\TranslatedPageContent;
use OpenStudio\CmsBundle\Partial\Catalogue\PickableItem;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The reports over the pages on a Symfony application: the statements of PageReportSql, run through DBAL. Text is
 * stored as it is given: the connection carries four-byte characters.
 */
final readonly class DbalPageReportRows implements PageReportRows
{
    public function __construct(
        private Connection $connection,
        private Languages $languages,
    ) {
    }

    public function documentsHolding(string $text): array
    {
        return $this->documentsOf(PageReportSql::documentsHolding($text));
    }

    public function documents(): array
    {
        return $this->documentsOf(PageReportSql::documents());
    }

    public function contentsOutOfTheBin(): array
    {
        $text = static fn (mixed $value): ?string => null === $value ? null : (string) $value;
        $date = static fn (mixed $value): ?\DateTimeImmutable => null === $value ? null : StoredTime::read((string) $value);

        return array_map(
            static fn (array $row): StoredPageContent => new StoredPageContent(
                (int) $row['id'],
                (int) $row['page_id'],
                (string) $row['locale'],
                $text($row['draft_document']),
                $text($row['draft_html']),
                $text($row['published_document']),
                $text($row['published_html']),
                $date($row['published_at']),
                null === $row['draft_updated_by'] ? null : (int) $row['draft_updated_by'],
                (int) $row['draft_version'],
                $text($row['draft_provenance']),
                $text($row['published_provenance']),
                $text($row['translated_from']),
                $text($row['source_fingerprint']),
                $date($row['created_at']),
                $date($row['updated_at']),
            ),
            $this->rows(...PageReportSql::contentsOutOfTheBin()),
        );
    }

    public function publishedHtmlHolding(array $words): array
    {
        if ([] === $words) {
            return [];
        }

        return $this->htmlOf(PageReportSql::publishedHtmlHolding($words));
    }

    public function publishedHtmlWithImagesOrLinks(\DateTimeInterface $now, int $offset, int $limit): array
    {
        return $this->htmlOf(PageReportSql::publishedHtmlWithImagesOrLinks($now, $offset, $limit));
    }

    public function translatedWithSource(?string $locale, ?array $pageIds): array
    {
        if ([] === $pageIds) {
            return [];
        }

        $translated = [];

        foreach ($this->rows(...PageReportSql::translatedWithSource($locale, $pageIds)) as $row) {
            $header = [];

            foreach (TranslatedPageContent::HEADER as $column) {
                $header[$column] = null === $row['source_'.$column] ? null : (string) $row['source_'.$column];
            }

            $translated[] = new TranslatedPageContent(
                (int) $row['page_id'],
                (string) $row['locale'],
                (string) $row['translated_from'],
                (string) $row['source_fingerprint'],
                (string) $row['source_draft'],
                $header,
            );
        }

        return $translated;
    }

    public function publishedPageCount(): int
    {
        return (int) $this->connection->fetchOne(...PageReportSql::publishedPageCount());
    }

    public function publishedCountsByLocale(): array
    {
        $counts = [];

        foreach ($this->rows(...PageReportSql::publishedCountsByLocale()) as $row) {
            $counts[(string) $row['locale']] = (int) $row['pages'];
        }

        return $counts;
    }

    public function lastChanged(string $locale, int $limit): array
    {
        return array_map(
            static fn (array $row): ChangedPage => new ChangedPage((int) $row['id'], null === $row['title'] ? null : (string) $row['title'], null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at'])),
            $this->rows(...PageReportSql::lastChanged($locale, $limit)),
        );
    }

    public function pickable(string $text, string $locale, array $leftOut, int $limit): array
    {
        return $this->pickables(PageReportSql::pickable($text, $locale, $leftOut, $limit, $this->languages->default()->locale));
    }

    public function countPickable(string $text, string $locale, array $leftOut): int
    {
        return (int) $this->connection->fetchOne(...PageReportSql::countPickable($text, $locale, $leftOut, $this->languages->default()->locale));
    }

    public function pickablePage(int $id, string $locale): ?PickableItem
    {
        return $this->pickables(PageReportSql::pickablePage($id, $locale, $this->languages->default()->locale))[0] ?? null;
    }

    /**
     * @param array{string, array<string, string|int>} $statement
     *
     * @return list<PickableItem>
     */
    private function pickables(array $statement): array
    {
        return array_map(PageReportSql::pickableItem(...), $this->rows(...$statement));
    }

    /**
     * @param array{string, list<string>} $statement
     *
     * @return list<PageContentDocuments>
     */
    private function documentsOf(array $statement): array
    {
        return array_map(
            static fn (array $row): PageContentDocuments => new PageContentDocuments((int) $row['page_id'], (string) $row['locale'], null === $row['draft_document'] ? null : (string) $row['draft_document'], null === $row['published_document'] ? null : (string) $row['published_document']),
            $this->rows(...$statement),
        );
    }

    /**
     * @param array{string, list<string>} $statement
     *
     * @return list<PublishedPageHtml>
     */
    private function htmlOf(array $statement): array
    {
        return array_map(
            static fn (array $row): PublishedPageHtml => new PublishedPageHtml((int) $row['page_id'], (string) $row['locale'], (string) $row['published_html']),
            $this->rows(...$statement),
        );
    }

    /**
     * @param array<string, string|int>|list<string> $bindings
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $bindings): array
    {
        return $this->connection->fetchAllAssociative($sql, $bindings);
    }
}

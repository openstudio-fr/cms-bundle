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

namespace TheliaCMS\Page;

use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Storage\SupplementaryCharacters;
use Propel\Runtime\ActiveQuery\Criteria;
use TheliaCMS\Model\CmsPageContentQuery;

/**
 * The content of the pages through the Propel model of `cms_page_content`, which spells out four-byte characters on
 * the way in (EncodesSupplementaryCharacters).
 *
 * Every read selects the columns, as an array: it never gives back an object of the instance pool, and it passes the
 * guard of the model by, so each text column is decoded here by SupplementaryCharacters::fromNumericReferences().
 */
final readonly class PropelPageContentRows implements PageContentRows
{
    public function find(int $pageId, string $locale): ?StoredPageContent
    {
        /** @var array<string, mixed>|null $row */
        $row = CmsPageContentQuery::create()
            ->filterByPageId($pageId)
            ->filterByLocale($locale)
            ->select(['Id', 'PageId', 'Locale', 'DraftDocument', 'DraftHtml', 'PublishedDocument', 'PublishedHtml', 'PublishedAt', 'DraftUpdatedBy', 'DraftVersion', 'DraftProvenance', 'PublishedProvenance', 'TranslatedFrom', 'SourceFingerprint', 'CreatedAt', 'UpdatedAt'])
            ->findOne();

        if (!\is_array($row)) {
            return null;
        }

        return new StoredPageContent(
            (int) $row['Id'],
            (int) $row['PageId'],
            (string) self::text($row['Locale']),
            self::text($row['DraftDocument']),
            self::text($row['DraftHtml']),
            self::text($row['PublishedDocument']),
            self::text($row['PublishedHtml']),
            self::date($row['PublishedAt']),
            null === $row['DraftUpdatedBy'] ? null : (int) $row['DraftUpdatedBy'],
            (int) $row['DraftVersion'],
            self::text($row['DraftProvenance']),
            self::text($row['PublishedProvenance']),
            self::text($row['TranslatedFrom']),
            self::text($row['SourceFingerprint']),
            self::date($row['CreatedAt']),
            self::date($row['UpdatedAt']),
        );
    }

    public function isPublished(int $pageId, string $locale): bool
    {
        return CmsPageContentQuery::create()
            ->filterByPageId($pageId)
            ->filterByLocale($locale)
            ->filterByPublishedAt(null, Criteria::ISNOTNULL)
            ->filterByPublishedHtml(null, Criteria::ISNOTNULL)
            ->exists();
    }

    public function publishedLocales(int $pageId): array
    {
        $locales = CmsPageContentQuery::create()
            ->filterByPageId($pageId)
            ->filterByPublishedAt(null, Criteria::ISNOTNULL)
            ->orderByLocale()
            ->select(['Locale'])
            ->find()
            ->toArray();

        return array_values(array_map(static fn (mixed $locale): string => (string) self::text($locale), $locales));
    }

    public function publishedHtmlOfKind(string $locale, int $model, string $kind): ?string
    {
        $rows = CmsPageContentQuery::create()
            ->filterByLocale($locale)
            ->filterByPublishedAt(null, Criteria::ISNOTNULL)
            ->useCmsPageQuery()
                ->filterByModel($model)
                ->filterByContentKind($kind)
                ->filterByDeletedAt(null, Criteria::ISNULL)
            ->endUse()
            ->orderByPageId()
            ->select(['PublishedHtml'])
            ->limit(1)
            ->find()
            ->toArray();

        return isset($rows[0]) ? self::text($rows[0]) : null;
    }

    private static function text(mixed $value): ?string
    {
        return null === $value ? null : SupplementaryCharacters::fromNumericReferences((string) $value);
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        return null === $value ? null : StoredTime::read((string) $value);
    }
}

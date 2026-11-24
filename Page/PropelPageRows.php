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

use OpenStudio\CmsBundle\Page\Storage\IndexablePageLocale;
use OpenStudio\CmsBundle\Page\Storage\ListedPage;
use OpenStudio\CmsBundle\Page\Storage\NextScheduledDates;
use OpenStudio\CmsBundle\Page\Storage\PageListingFilter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Storage\SupplementaryCharacters;
use Propel\Runtime\Propel;
use TheliaCMS\Model\CmsPageI18nQuery;
use TheliaCMS\Model\CmsPageQuery;

/**
 * The pages through the Propel models of `cms_page` and `cms_page_i18n`, which spell out four-byte characters on the
 * way in (EncodesSupplementaryCharacters).
 *
 * Every read selects the columns, as an array: it never gives back the object an earlier save left in the instance
 * pool (which a refused write can leave modified), and it passes the guard of the models by, so each text column is
 * decoded here by SupplementaryCharacters::fromNumericReferences().
 */
final readonly class PropelPageRows implements PageRows
{
    public function find(int $id): ?StoredPage
    {
        /** @var array<string, mixed>|null $row */
        $row = CmsPageQuery::create()
            ->filterById($id)
            ->select(['Id', 'Parent', 'Position', 'Visible', 'PageType', 'Model', 'ContentKind', 'TitleBand', 'Fields', 'ImageId', 'TagId', 'PublishAt', 'UnpublishAt', 'DeletedAt', 'CreatedBy', 'UpdatedBy', 'CreatedAt', 'UpdatedAt'])
            ->findOne();

        if (!\is_array($row)) {
            return null;
        }

        return new StoredPage(
            (int) $row['Id'],
            (int) $row['Parent'],
            (int) $row['Position'],
            (int) $row['Visible'],
            (string) self::text($row['PageType']),
            (int) $row['Model'],
            self::text($row['ContentKind']),
            (int) $row['TitleBand'],
            self::text($row['Fields']),
            self::number($row['ImageId']),
            self::number($row['TagId']),
            self::date($row['PublishAt']),
            self::date($row['UnpublishAt']),
            self::date($row['DeletedAt']),
            self::number($row['CreatedBy']),
            self::number($row['UpdatedBy']),
            self::date($row['CreatedAt']),
            self::date($row['UpdatedAt']),
        );
    }

    public function textsIn(int $id, string $locale): StoredPageTexts
    {
        /** @var array<string, mixed>|null $row */
        $row = CmsPageI18nQuery::create()
            ->filterById($id)
            ->filterByLocale($locale)
            ->select(['Title', 'Slug', 'FixedUrl', 'Chapo', 'Description', 'MetaTitle', 'MetaDescription', 'OgTitle', 'OgDescription', 'OgImageId', 'TwitterCard', 'Canonical', 'Noindex', 'Nofollow', 'TranslatedFields'])
            ->findOne();

        if (!\is_array($row)) {
            return new StoredPageTexts($locale);
        }

        return new StoredPageTexts(
            $locale,
            self::text($row['Title']),
            self::text($row['Slug']),
            self::text($row['FixedUrl']),
            self::text($row['Chapo']),
            self::text($row['Description']),
            self::text($row['MetaTitle']),
            self::text($row['MetaDescription']),
            self::text($row['OgTitle']),
            self::text($row['OgDescription']),
            self::number($row['OgImageId']),
            self::text($row['TwitterCard']),
            self::text($row['Canonical']),
            (int) $row['Noindex'],
            (int) $row['Nofollow'],
            self::text($row['TranslatedFields']),
        );
    }

    public function publishedListing(string $locale, PageListingFilter $filter = new PageListingFilter()): array
    {
        if ([] === $filter->ids) {
            return [];
        }

        $where = ['p.deleted_at IS NULL', 'p.visible = 1', 'p.model = 0', 'c.published_at IS NOT NULL', 'c.published_html IS NOT NULL'];
        $bindings = ['locale' => $locale, 'content_locale' => $locale];

        if (null !== $filter->pageType) {
            $where[] = 'p.page_type = :page_type';
            $bindings['page_type'] = $filter->pageType;
        }

        if (null !== $filter->tagId) {
            $where[] = 'p.tag_id = :tag_id';
            $bindings['tag_id'] = $filter->tagId;
        }

        if (null !== $filter->ids) {
            $where[] = 'p.id IN ('.implode(',', array_map(intval(...), $filter->ids)).')';
        }

        if (null !== $filter->titleContains) {
            // The column holds a four-byte character as a reference: the part asked for is written the same way.
            $part = (string) SupplementaryCharacters::toNumericReferences($filter->titleContains);
            $where[] = 'i.title LIKE :title';
            $bindings['title'] = '%'.addcslashes($part, '%_\\').'%';
        }

        if (null !== $filter->excludingId) {
            $where[] = 'p.id <> :excluded';
            $bindings['excluded'] = $filter->excludingId;
        }

        $statement = Propel::getConnection('TheliaMain')->prepare(
            'SELECT p.id, p.parent, p.position, p.visible, p.page_type, p.model, p.content_kind, p.title_band, p.fields, p.image_id, p.tag_id,'
            .' p.publish_at, p.unpublish_at, p.deleted_at, p.created_by, p.updated_by, p.created_at, p.updated_at,'
            .' i.title, i.slug, i.fixed_url, i.chapo, i.description, i.meta_title, i.meta_description, i.og_title, i.og_description,'
            .' i.og_image_id, i.twitter_card, i.canonical, i.noindex, i.nofollow, i.translated_fields, c.published_at AS content_published_at'
            .' FROM cms_page p'
            .' INNER JOIN cms_page_content c ON c.page_id = p.id AND c.locale = :content_locale'
            .' LEFT JOIN cms_page_i18n i ON i.id = p.id AND i.locale = :locale'
            .' WHERE '.implode(' AND ', $where).' ORDER BY p.id'
        );
        $statement->execute($bindings);

        $listed = [];

        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $listed[] = new ListedPage(
                new StoredPage(
                    (int) $row['id'],
                    (int) $row['parent'],
                    (int) $row['position'],
                    (int) $row['visible'],
                    (string) self::text($row['page_type']),
                    (int) $row['model'],
                    self::text($row['content_kind']),
                    (int) $row['title_band'],
                    self::text($row['fields']),
                    self::number($row['image_id']),
                    self::number($row['tag_id']),
                    self::date($row['publish_at']),
                    self::date($row['unpublish_at']),
                    self::date($row['deleted_at']),
                    self::number($row['created_by']),
                    self::number($row['updated_by']),
                    self::date($row['created_at']),
                    self::date($row['updated_at']),
                ),
                new StoredPageTexts(
                    $locale,
                    self::text($row['title']),
                    self::text($row['slug']),
                    self::text($row['fixed_url']),
                    self::text($row['chapo']),
                    self::text($row['description']),
                    self::text($row['meta_title']),
                    self::text($row['meta_description']),
                    self::text($row['og_title']),
                    self::text($row['og_description']),
                    self::number($row['og_image_id']),
                    self::text($row['twitter_card']),
                    self::text($row['canonical']),
                    (int) $row['noindex'],
                    (int) $row['nofollow'],
                    self::text($row['translated_fields']),
                ),
                self::date($row['content_published_at']),
            );
        }

        return $listed;
    }

    public function childrenOf(array $parents): array
    {
        if ([] === $parents) {
            return [];
        }

        $statement = Propel::getConnection('TheliaMain')->prepare(
            'SELECT id FROM cms_page WHERE parent IN ('.implode(',', array_map(intval(...), $parents)).') ORDER BY id'
        );
        $statement->execute();

        return array_map(intval(...), $statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function indexableLocales(array $locales): array
    {
        if ([] === $locales) {
            return [];
        }

        $marks = implode(',', array_fill(0, \count($locales), '?'));
        $statement = Propel::getConnection('TheliaMain')->prepare(
            'SELECT p.id, c.locale, c.published_at, p.publish_at, p.unpublish_at'
            .' FROM cms_page p'
            .' INNER JOIN cms_page_content c ON c.page_id = p.id'
            .' LEFT JOIN cms_page_i18n i ON i.id = p.id AND i.locale = c.locale'
            .' WHERE p.deleted_at IS NULL AND p.visible = 1 AND p.model = 0'
            .' AND c.locale IN ('.$marks.') AND c.published_at IS NOT NULL AND c.published_html IS NOT NULL'
            .' AND COALESCE(i.noindex, 0) = 0 ORDER BY p.id, c.locale'
        );
        $statement->execute($locales);

        $rows = [];

        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $rows[] = new IndexablePageLocale(
                (int) $row['id'],
                (string) $row['locale'],
                StoredTime::read((string) $row['published_at']),
                self::date($row['publish_at']),
                self::date($row['unpublish_at']),
            );
        }

        return $rows;
    }

    public function nextScheduledDates(\DateTimeInterface $after): NextScheduledDates
    {
        $bound = StoredTime::of($after);
        $statement = Propel::getConnection('TheliaMain')->prepare(
            'SELECT MIN(CASE WHEN publish_at > :after THEN publish_at END) AS next_publication,'
            .' MIN(CASE WHEN unpublish_at > :after_removal THEN unpublish_at END) AS next_removal'
            .' FROM cms_page WHERE deleted_at IS NULL AND visible = 1 AND model = 0'
        );
        $statement->execute(['after' => $bound, 'after_removal' => $bound]);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);

        return \is_array($row)
            ? new NextScheduledDates(self::date($row['next_publication']), self::date($row['next_removal']))
            : new NextScheduledDates(null, null);
    }

    private static function text(mixed $value): ?string
    {
        return null === $value ? null : SupplementaryCharacters::fromNumericReferences((string) $value);
    }

    private static function number(mixed $value): ?int
    {
        return null === $value ? null : (int) $value;
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        return null === $value ? null : StoredTime::read((string) $value);
    }
}

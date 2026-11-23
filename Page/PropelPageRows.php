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

use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Storage\SupplementaryCharacters;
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

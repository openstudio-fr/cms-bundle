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

namespace OpenStudio\CmsBundle\Page\Storage;

use OpenStudio\CmsBundle\Page\Admin\PageDate;
use OpenStudio\CmsBundle\Page\Admin\PageSort;
use OpenStudio\CmsBundle\Page\Admin\PageStatusSql;

/**
 * The statements of the back-office list (PageListRows), written once for the two adapters: the Propel adapter runs
 * them on the connection of Thelia, the DBAL adapter on the one of Symfony, so the two keep the same rows in the same
 * order. Each method gives the statement and the strings to bind to its `?`; the numbers are written into it as
 * integers, and the only text bound is a language, a search or a day.
 *
 * Names are those of the tables of `Config/TheliaMain.sql`, with no alias for the pages, so the conditions of
 * PageStatusSql and PageDate read them as they are.
 */
final class PageListSql
{
    private const string PAGE = '`cms_page`';

    private const string TEXTS = '`cms_page_i18n`';

    /** The columns of a page, then its title in the language joined. */
    private const string SELECT = 'SELECT `cms_page`.`id`, `cms_page`.`parent`, `cms_page`.`position`, `cms_page`.`visible`, `cms_page`.`page_type`, `cms_page`.`model`,'
        .' `cms_page`.`content_kind`, `cms_page`.`title_band`, `cms_page`.`fields`, `cms_page`.`image_id`, `cms_page`.`tag_id`, `cms_page`.`publish_at`,'
        .' `cms_page`.`unpublish_at`, `cms_page`.`deleted_at`, `cms_page`.`created_by`, `cms_page`.`updated_by`, `cms_page`.`created_at`, `cms_page`.`updated_at`,'
        .' `cms_page_i18n`.`title` AS `text_title` FROM `cms_page`';

    private const string TEXTS_JOIN = ' LEFT JOIN `cms_page_i18n` ON `cms_page_i18n`.`id` = `cms_page`.`id` AND `cms_page_i18n`.`locale` = ?';

    /**
     * @param list<int> $parents
     *
     * @return array{string, list<string>}
     */
    public static function tree(string $locale, array $parents): array
    {
        return [
            self::SELECT.self::TEXTS_JOIN.' WHERE '.self::PAGE.'.`deleted_at` IS NULL AND '.self::PAGE.'.`model` = 0 AND '.self::PAGE.'.`parent` IN ('.self::numbers($parents).')'
            .' ORDER BY '.self::PAGE.'.`parent`, '.self::PAGE.'.`position`, '.self::PAGE.'.`id`',
            [$locale],
        ];
    }

    /**
     * @return array{string, list<string>}
     */
    public static function matching(string $locale, PageListCriteria $criteria, int $offset, int $limit): array
    {
        [$from, $bindings] = self::from($locale, $criteria);

        return [
            self::SELECT.$from.self::order($criteria).' LIMIT '.max(0, $limit).' OFFSET '.max(0, $offset),
            $bindings,
        ];
    }

    /**
     * @return array{string, list<string>}
     */
    public static function count(string $locale, PageListCriteria $criteria): array
    {
        [$from, $bindings] = self::from($locale, $criteria);

        return ['SELECT COUNT(*) FROM `cms_page`'.$from, $bindings];
    }

    /**
     * @param list<int> $ids
     *
     * @return array{string, list<string>}
     */
    public static function contents(array $ids, string $locale): array
    {
        return [
            'SELECT `id`, `page_id`, `locale`, `draft_document`, `draft_html`, `published_document`, `published_html`, `published_at`, `draft_updated_by`,'
            .' `draft_version`, `draft_provenance`, `published_provenance`, `translated_from`, `source_fingerprint`, `created_at`, `updated_at`'
            .' FROM `cms_page_content` WHERE `page_id` IN ('.self::numbers($ids).') AND `locale` = ? ORDER BY `page_id`',
            [$locale],
        ];
    }

    /**
     * @param list<int> $ids
     *
     * @return array{string, list<string>}
     */
    public static function otherTitles(array $ids, string $locale): array
    {
        return [
            'SELECT `id`, `title` FROM `cms_page_i18n` WHERE `id` IN ('.self::numbers($ids).') AND `locale` <> ? AND `title` IS NOT NULL ORDER BY `id`, `locale`',
            [$locale],
        ];
    }

    /**
     * @param list<int> $ids
     *
     * @return array{string, list<string>}
     */
    public static function ancestors(array $ids, string $locale): array
    {
        return [
            'SELECT `cms_page`.`id`, `cms_page`.`parent`, `cms_page_i18n`.`title` FROM `cms_page`'.self::TEXTS_JOIN.' WHERE `cms_page`.`id` IN ('.self::numbers($ids).') ORDER BY `cms_page`.`id`',
            [$locale],
        ];
    }

    /**
     * The joins and the conditions the criteria asks, after `FROM cms_page`.
     *
     * @return array{string, list<string>}
     */
    private static function from(string $locale, PageListCriteria $criteria): array
    {
        $sql = self::TEXTS_JOIN;
        $bindings = [$locale];

        // One join of the content row serves the states, the date of the last change and the one of the publication.
        if ($criteria->readsTheContent()) {
            $sql .= PageStatusSql::joinContent();
            $bindings[] = $locale;
        }

        // The models of the page types are reached from their type.
        $where = [self::PAGE.'.`deleted_at` IS NULL', self::PAGE.'.`model` = 0'];

        if ('' !== $criteria->search) {
            // Looked for in the title of the language listed, which is the one the rows show: matching a title the
            // screen does not display returns pages an editor cannot recognise.
            $where[] = self::TEXTS.'.`title` LIKE ?';
            $bindings[] = '%'.$criteria->search.'%';
        }

        if (null !== $criteria->visible) {
            $where[] = self::PAGE.'.`visible` = '.($criteria->visible ? 1 : 0);
        }

        if ($criteria->untagged) {
            $where[] = self::PAGE.'.`tag_id` IS NULL';
        } elseif (null !== $criteria->tagId) {
            $where[] = self::PAGE.'.`tag_id` = '.$criteria->tagId;
        }

        if (null !== $criteria->pageType) {
            $where[] = self::PAGE.'.`page_type` = ?';
            $bindings[] = $criteria->pageType;
        }

        if (null !== $criteria->author) {
            $where[] = self::PAGE.'.`updated_by` = '.$criteria->author;
        }

        if (null !== $criteria->inside) {
            $where[] = self::PAGE.'.`parent` = '.$criteria->inside;
        }

        if ([] !== $criteria->statuses) {
            $where[] = '('.PageStatusSql::restrictTo($criteria->statuses, $criteria->now).')';
        }

        if (null !== $criteria->date) {
            // The dates are compared as they are written, in the time zone of the shop, which is the one the screens
            // show them in. Both days are kept: the end is before the next day starts.
            if (null !== $criteria->from) {
                $where[] = '('.$criteria->date->sql().') >= ?';
                $bindings[] = $criteria->from->format('Y-m-d 00:00:00');
            }

            if (null !== $criteria->to) {
                $where[] = '('.$criteria->date->sql().') < ?';
                $bindings[] = $criteria->to->modify('+1 day')->format('Y-m-d 00:00:00');
            }
        }

        return [$sql.' WHERE '.implode(' AND ', $where), $bindings];
    }

    /**
     * The sort asked, by title when none is, by position among the pages of one page.
     *
     * The pages with nothing to sort on come last in both directions: a page with no title in this language sorted
     * first would push the pages that have one off the first screen. The identifier settles a tie, so a row cannot
     * show up on two pages of results.
     */
    private static function order(PageListCriteria $criteria): string
    {
        // The pages of one page, unsorted, come in the order of the site: the one of its menus, and the one a move changes.
        if (null !== $criteria->inside && null === $criteria->sort) {
            return ' ORDER BY '.self::PAGE.'.`position`, '.self::PAGE.'.`id`';
        }

        $sort = $criteria->sort ?? PageSort::Title;
        $direction = $criteria->descending ? 'DESC' : 'ASC';
        $value = match ($sort) {
            PageSort::Title => self::TEXTS.'.`title`',
            PageSort::Modified => PageDate::Modified->sql(),
            PageSort::Created => self::PAGE.'.`created_at`',
        };
        $missing = PageSort::Title === $sort ? "COALESCE({$value}, '') = ''" : "({$value}) IS NULL";

        return " ORDER BY (CASE WHEN {$missing} THEN 1 ELSE 0 END) ASC, ({$value}) {$direction}, ".self::PAGE.".`id` {$direction}";
    }

    /**
     * @param list<int> $numbers
     */
    private static function numbers(array $numbers): string
    {
        return implode(',', array_map(intval(...), $numbers));
    }
}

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
use OpenStudio\CmsBundle\Page\Admin\PageStatus;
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
     * The pages in the bin with their title in the language, the last binned first. Neither the models nor the contents of a kind
     * (`model` is not 0 for both) are in the bin of the screen. A search is looked for in the title of the language, as the list does.
     *
     * @return array{string, list<string>}
     */
    public static function binned(string $locale, string $search): array
    {
        $bindings = [$locale];
        $where = self::PAGE.'.`deleted_at` IS NOT NULL AND '.self::PAGE.'.`model` = 0';

        if ('' !== $search) {
            $where .= ' AND '.self::TEXTS.'.`title` LIKE ?';
            $bindings[] = '%'.$search.'%';
        }

        return [self::SELECT.self::TEXTS_JOIN.' WHERE '.$where.' ORDER BY '.self::PAGE.'.`deleted_at` DESC, '.self::PAGE.'.`id` DESC', $bindings];
    }

    /**
     * One number: how many ordinary pages are in the bin (`$inBin`) or out of it.
     *
     * @return array{string, list<string>}
     */
    public static function countOrdinary(bool $inBin): array
    {
        return ['SELECT COUNT(*) FROM `cms_page` WHERE `deleted_at` IS '.($inBin ? 'NOT NULL' : 'NULL').' AND `model` = 0', []];
    }

    /**
     * One row, a column by state (named by `statusColumn()`): how many live ordinary pages are in each state in the
     * language, decided at `$now`. The same content join and the same conditions as the filter of the list.
     *
     * @return array{string, list<string>}
     */
    public static function statusCounts(string $locale, \DateTimeInterface $now): array
    {
        $columns = array_map(
            static fn (PageStatus $status): string => 'COALESCE(SUM(CASE WHEN '.PageStatusSql::sqlFor($status, $now).' THEN 1 ELSE 0 END), 0) AS `'.self::statusColumn($status).'`',
            PageStatus::cases(),
        );

        return [
            'SELECT '.implode(', ', $columns).' FROM `cms_page`'.PageStatusSql::joinContent().' WHERE '.self::PAGE.'.`deleted_at` IS NULL AND '.self::PAGE.'.`model` = 0',
            [$locale],
        ];
    }

    public static function statusColumn(PageStatus $status): string
    {
        return 'count_'.(string) preg_replace('/\W/', '_', $status->value);
    }

    /**
     * `parent` and `children` for each page with live ordinary pages under it.
     *
     * @return array{string, list<string>}
     */
    public static function childCounts(): array
    {
        return ['SELECT `parent`, COUNT(*) AS `children` FROM `cms_page` WHERE `deleted_at` IS NULL AND `model` = 0 GROUP BY `parent` ORDER BY `parent`', []];
    }

    /**
     * `id` and `name` of the administrators who changed a live ordinary page last, the accounts by name then the ones
     * gone (no name) by id. The accounts are the table the host keeps them in, joined as `author`; `$name` is the SQL
     * that gives the name from it, null when the account is gone. The order is that of `utf8mb4_general_ci`, whatever
     * the character set of the table of the accounts: a site come from Thelia 2 can keep it in utf8mb3, where that
     * collation is refused (error 1253) unless the name is converted first.
     *
     * @return array{string, list<string>}
     */
    public static function authors(string $accounts, string $name): array
    {
        return [
            'SELECT DISTINCT `cms_page`.`updated_by` AS `id`, ('.$name.') AS `name` FROM `cms_page` LEFT JOIN `'.$accounts.'` `author` ON `author`.`id` = `cms_page`.`updated_by`'
            .' WHERE `cms_page`.`updated_by` IS NOT NULL AND `cms_page`.`deleted_at` IS NULL AND `cms_page`.`model` = 0'
            .' ORDER BY (`name` IS NULL), CONVERT(`name` USING utf8mb4) COLLATE utf8mb4_general_ci, `id`',
            [],
        ];
    }

    /**
     * @return array{string, list<string>}
     */
    public static function idsOfTag(int $tagId): array
    {
        return ['SELECT `id` FROM `cms_page` WHERE `tag_id` = '.$tagId.' ORDER BY `parent`, `position`, `id`', []];
    }

    /**
     * @return array{string, list<string>}
     */
    public static function idsOfType(string $code): array
    {
        return ['SELECT `id` FROM `cms_page` WHERE `page_type` = ? AND `model` = 0 ORDER BY `id`', [$code]];
    }

    /**
     * @return array{string, list<string>}
     */
    public static function countsByTag(): array
    {
        return ['SELECT `tag_id`, COUNT(*) AS `pages` FROM `cms_page` WHERE `tag_id` IS NOT NULL GROUP BY `tag_id` ORDER BY `tag_id`', []];
    }

    /**
     * @return array{string, list<string>}
     */
    public static function countsByType(): array
    {
        return ['SELECT `page_type`, COUNT(*) AS `pages` FROM `cms_page` WHERE `model` = 0 GROUP BY `page_type` ORDER BY `page_type`', []];
    }

    /**
     * @return array{string, list<string>}
     */
    public static function modelIdsByType(): array
    {
        return ['SELECT `page_type`, MIN(`id`) AS `id` FROM `cms_page` WHERE `model` = 1 AND `deleted_at` IS NULL GROUP BY `page_type` ORDER BY `page_type`', []];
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

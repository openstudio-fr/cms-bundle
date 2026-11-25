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

namespace OpenStudio\CmsBundle\Page\Admin;

use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The publication state of a page, expressed for the database.
 *
 * There is already one description of that state, in PageStatus::resolve(), and
 * it is the one the rest of the module trusts. This is a second one, and a second
 * description of the same rule is exactly the kind of thing that agrees with the
 * first for a year and then quietly stops.
 *
 * It exists because a listing that keeps only the drafts has to keep them before
 * it counts and before it cuts a page of fifty rows. Deciding in PHP would mean
 * loading the whole site to show fifty lines of it, which is the problem the
 * filter was added to solve.
 *
 * Both adapters of the list run these conditions as they are, and what keeps the
 * two descriptions honest is the contract of the port (PageListRowsContract),
 * which stores a page in each of the states and at each boundary of the dates,
 * and asserts that the rows kept are the ones PageStatus::resolve() names.
 *
 * The instant is the one of the core's clock, to the second (StoredTime), written
 * into the clause: never the database's NOW().
 */
final readonly class PageStatusSql
{
    /** The table of the pages, as the conditions name it. */
    public const string PAGE = 'cms_page';

    /** Alias of the content row joined for the locale being listed. */
    public const string CONTENT_ALIAS = 'state_content';

    /**
     * The join of the content row of one locale, left: a page with no translation
     * in that locale is a draft there, not an absent page. One `?` to bind, the
     * locale.
     */
    public static function joinContent(): string
    {
        return ' LEFT JOIN `cms_page_content` `'.self::CONTENT_ALIAS.'` ON `'.self::CONTENT_ALIAS.'`.`page_id` = `'.self::PAGE.'`.`id` AND `'.self::CONTENT_ALIAS.'`.`locale` = ?';
    }

    /**
     * The condition that keeps only the pages in one of the given states: an
     * empty string for an empty list, which the caller does not ask for.
     *
     * @param list<PageStatus> $statuses
     */
    public static function restrictTo(array $statuses, \DateTimeInterface $now): string
    {
        return implode(' OR ', array_map(static fn (PageStatus $status): string => '('.self::sqlFor($status, $now).')', $statuses));
    }

    /**
     * The condition that holds for exactly the pages PageStatus::resolve() would
     * name with this state.
     *
     * `$now` is written into the clause rather than bound, because the same clause
     * is used in a sum of five conditions. It is formatted by StoredTime, which can
     * only produce digits, dashes, colons and spaces: no caller can put anything
     * else in there, whatever it passes.
     */
    public static function sqlFor(PageStatus $status, \DateTimeInterface $now): string
    {
        $page = '`'.self::PAGE.'`';
        $content = '`'.self::CONTENT_ALIAS.'`';
        $stamp = "'".StoredTime::of($now)."'";

        $live = $content.'.`published_at` IS NOT NULL';
        $hidden = '('.$page.'.`visible` <> 1)';
        $expired = '('.$page.'.`unpublish_at` IS NOT NULL AND '.$page.'.`unpublish_at` <= '.$stamp.')';
        $awaited = '('.$page.'.`publish_at` IS NOT NULL AND '.$page.'.`publish_at` > '.$stamp.')';
        $touchedSince = '('.$content.'.`updated_at` IS NOT NULL AND '.$content.'.`updated_at` > '.$content.'.`published_at`)';

        // Same order of decisions as PageStatus::resolve(), so the two can be read
        // side by side.
        $onlineNow = $live.' AND NOT '.$hidden.' AND NOT '.$expired.' AND NOT '.$awaited;

        return match ($status) {
            PageStatus::Draft => $content.'.`published_at` IS NULL',
            PageStatus::Unpublished => $live.' AND ('.$hidden.' OR '.$expired.')',
            PageStatus::Scheduled => $live.' AND NOT '.$hidden.' AND NOT '.$expired.' AND '.$awaited,
            PageStatus::ModifiedSincePublish => $onlineNow.' AND '.$touchedSince,
            PageStatus::Published => $onlineNow.' AND NOT '.$touchedSince,
        };
    }
}

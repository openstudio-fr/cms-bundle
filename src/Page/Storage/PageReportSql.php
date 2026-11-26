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

use OpenStudio\CmsBundle\Partial\Catalogue\PickableItem;
use OpenStudio\CmsBundle\Partial\Catalogue\TranslatedTitle;
use OpenStudio\CmsBundle\Partial\Catalogue\TreeOrder;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The statements of the reports over the pages (PageReportRows), written once for the two adapters: the Propel adapter
 * runs them on the connection of Thelia, the DBAL adapter on the one of Symfony. Each method gives the statement and
 * what to bind to it, the numbers being written into it as integers.
 *
 * A text searched is escaped here (`%`, `_` and `\` are the characters themselves); the adapter that stores text in
 * another form spells it out before it comes here. Only the tables of the module are read: no join with a table of
 * the host, so no collation to convert.
 */
final class PageReportSql
{
    /** The columns of the header the translations are compared on, in the order `TranslatedPageContent::HEADER` gives. */
    private const string HEADER = 'h.title AS source_title, h.chapo AS source_chapo, h.description AS source_description, h.og_title AS source_og_title, h.og_description AS source_og_description';

    /** Read through `TreeOrder`: the title, the titles above, the place in the tree. */
    private const string PICKABLE = <<<'SQL'
        SELECT p.id, node.title, path.trail, p.visible, p.deleted_at
        FROM cms_page p
        JOIN tree_node node ON node.id = p.id
        JOIN tree_path path ON path.id = p.id
        SQL;

    /**
     * @return array{string, list<string>}
     */
    public static function documentsHolding(string $text): array
    {
        $like = self::contains($text);

        return [
            'SELECT c.page_id, c.locale, c.draft_document, c.published_document FROM cms_page_content c'
            .' JOIN cms_page p ON p.id = c.page_id AND p.deleted_at IS NULL'
            .' WHERE c.draft_document LIKE ? OR c.published_document LIKE ? ORDER BY c.page_id, c.locale',
            [$like, $like],
        ];
    }

    /**
     * Every column of the content of the pages out of the bin, by page then language.
     *
     * @return array{string, list<string>}
     */
    public static function contentsOutOfTheBin(): array
    {
        return [
            'SELECT c.id, c.page_id, c.locale, c.draft_document, c.draft_html, c.published_document, c.published_html, c.published_at,'
            .' c.draft_updated_by, c.draft_version, c.draft_provenance, c.published_provenance, c.translated_from, c.source_fingerprint,'
            .' c.created_at, c.updated_at FROM cms_page_content c'
            .' JOIN cms_page p ON p.id = c.page_id AND p.deleted_at IS NULL ORDER BY c.page_id, c.locale',
            [],
        ];
    }

    /**
     * @return array{string, list<string>}
     */
    public static function documents(): array
    {
        return [
            'SELECT c.page_id, c.locale, c.draft_document, c.published_document FROM cms_page_content c'
            .' JOIN cms_page p ON p.id = c.page_id AND p.deleted_at IS NULL ORDER BY c.page_id, c.locale',
            [],
        ];
    }

    /**
     * @param list<string> $words at least one
     *
     * @return array{string, list<string>}
     */
    public static function publishedHtmlHolding(array $words): array
    {
        $conditions = array_fill(0, \count($words), 'c.published_html LIKE ?');

        return [
            'SELECT c.page_id, c.locale, c.published_html FROM cms_page_content c'
            .' JOIN cms_page p ON p.id = c.page_id AND p.deleted_at IS NULL'
            .' WHERE c.published_at IS NOT NULL AND ('.implode(' OR ', $conditions).') ORDER BY c.page_id, c.locale',
            array_map(self::contains(...), $words),
        ];
    }

    /**
     * @return array{string, list<string>}
     */
    public static function publishedHtmlWithImagesOrLinks(\DateTimeInterface $now, int $offset, int $limit): array
    {
        $instant = StoredTime::of($now);

        return [
            'SELECT c.page_id, c.locale, c.published_html FROM cms_page_content c'
            .' INNER JOIN cms_page p ON p.id = c.page_id'
            .' WHERE c.published_at IS NOT NULL AND c.published_html IS NOT NULL'
            ." AND (c.published_html LIKE '%<img%' OR c.published_html LIKE '%<a%')"
            .' AND p.deleted_at IS NULL AND p.visible = 1 AND p.model = 0'
            .' AND (p.publish_at IS NULL OR p.publish_at <= ?) AND (p.unpublish_at IS NULL OR p.unpublish_at > ?)'
            .' ORDER BY c.page_id, c.locale LIMIT '.max(0, $limit).' OFFSET '.max(0, $offset),
            [$instant, $instant],
        ];
    }

    /**
     * @param list<int>|null $pageIds
     *
     * @return array{string, list<string>}
     */
    public static function translatedWithSource(?string $locale, ?array $pageIds): array
    {
        $sql = 'SELECT t.page_id, t.locale, t.translated_from, t.source_fingerprint, s.draft_document AS source_draft, '.self::HEADER
            .' FROM cms_page_content t'
            .' JOIN cms_page p ON p.id = t.page_id AND p.deleted_at IS NULL AND p.model = 0'
            .' JOIN cms_page_content s ON s.page_id = t.page_id AND s.locale = t.translated_from'
            .' LEFT JOIN cms_page_i18n h ON h.id = t.page_id AND h.locale = t.translated_from'
            .' WHERE t.translated_from IS NOT NULL AND t.source_fingerprint IS NOT NULL AND s.draft_document IS NOT NULL';
        $bindings = [];

        if (null !== $locale) {
            $sql .= ' AND t.locale = ?';
            $bindings[] = $locale;
        }

        if (null !== $pageIds) {
            $sql .= ' AND t.page_id IN ('.implode(',', array_map(intval(...), $pageIds)).')';
        }

        return [$sql.' ORDER BY t.page_id, t.locale', $bindings];
    }

    /**
     * @return array{string, list<string>}
     */
    public static function publishedPageCount(): array
    {
        return [
            'SELECT COUNT(DISTINCT c.page_id) FROM cms_page_content c JOIN cms_page p ON p.id = c.page_id AND p.deleted_at IS NULL AND p.model = 0 WHERE c.published_at IS NOT NULL',
            [],
        ];
    }

    /**
     * @return array{string, list<string>}
     */
    public static function publishedCountsByLocale(): array
    {
        return [
            'SELECT c.locale, COUNT(*) AS pages FROM cms_page_content c JOIN cms_page p ON p.id = c.page_id AND p.deleted_at IS NULL AND p.model = 0 WHERE c.published_at IS NOT NULL GROUP BY c.locale',
            [],
        ];
    }

    /**
     * @return array{string, list<string>}
     */
    public static function lastChanged(string $locale, int $limit): array
    {
        return [
            'SELECT p.id, i.title, p.updated_at FROM cms_page p LEFT JOIN cms_page_i18n i ON i.id = p.id AND i.locale = ?'
            .' WHERE p.deleted_at IS NULL AND p.model = 0 ORDER BY p.updated_at DESC, p.id DESC LIMIT '.max(0, $limit),
            [$locale],
        ];
    }

    /**
     * @param list<int>   $leftOut
     * @param string|null $defaultLocale the default language of the application, null for the one the `lang` table of Thelia holds
     *
     * @return array{string, array<string, string>}
     */
    public static function pickable(string $text, string $locale, array $leftOut, int $limit, ?string $defaultLocale = null): array
    {
        [$where, $bindings] = self::pickableMatching($text, $locale, $leftOut, $defaultLocale);

        return [self::tree($defaultLocale).self::PICKABLE.$where.' ORDER BY path.sort_key, p.id LIMIT '.max(0, $limit), $bindings];
    }

    /**
     * @param list<int> $leftOut
     *
     * @return array{string, array<string, string>}
     */
    public static function countPickable(string $text, string $locale, array $leftOut, ?string $defaultLocale = null): array
    {
        [$where, $bindings] = self::pickableMatching($text, $locale, $leftOut, $defaultLocale);

        return [TreeOrder::countOf(self::tree($defaultLocale).self::PICKABLE.$where), $bindings];
    }

    /**
     * @return array{string, array<string, string|int>}
     */
    public static function pickablePage(int $id, string $locale, ?string $defaultLocale = null): array
    {
        return [self::tree($defaultLocale).self::PICKABLE.' WHERE p.model = 0 AND p.id = :id LIMIT 1', ['locale' => $locale, 'id' => $id] + self::defaultBinding($defaultLocale)];
    }

    /**
     * @param array<string, mixed> $row `title` and `trail` as the host gives them back
     */
    public static function pickableItem(array $row): PickableItem
    {
        return new PickableItem(
            (int) $row['id'],
            TreeOrder::name((string) $row['title'], $row['trail']),
            1 === (int) $row['visible'],
            null !== $row['deleted_at'],
            (string) $row['title'],
            $row['trail'],
        );
    }

    /**
     * @param list<int> $leftOut
     *
     * @return array{string, array<string, string>}
     */
    private static function pickableMatching(string $text, string $locale, array $leftOut, ?string $defaultLocale): array
    {
        $where = ' WHERE p.model = 0 AND p.deleted_at IS NULL';

        if ([] !== $leftOut) {
            $where .= ' AND p.id NOT IN ('.implode(', ', array_map(intval(...), $leftOut)).')';
        }

        return [$where.' AND '.TreeOrder::searched('node', 'path').' LIKE :contains', ['locale' => $locale, 'contains' => self::contains($text)] + self::defaultBinding($defaultLocale)];
    }

    /**
     * With the title in another language, so a record written in one language only stays findable. The language tried
     * first among the others is the default one of the host: the `lang` table of Thelia when `$defaultLocale` is null,
     * else the locale an application with no such table gives, bound as `:default_locale`.
     */
    private static function tree(?string $defaultLocale): string
    {
        return TreeOrder::with('cms_page', 'cms_page_i18n', null === $defaultLocale ? TranslatedTitle::DEFAULT_LOCALE : ':default_locale');
    }

    /**
     * @return array<string, string>
     */
    private static function defaultBinding(?string $defaultLocale): array
    {
        return null === $defaultLocale ? [] : ['default_locale' => $defaultLocale];
    }

    /** The pattern of a `LIKE` that finds the text as it is, wildcards and escape included. */
    private static function contains(string $text): string
    {
        return '%'.addcslashes($text, '%_\\').'%';
    }
}

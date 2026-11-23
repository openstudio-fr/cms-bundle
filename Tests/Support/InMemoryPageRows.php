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

use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The pages in memory, for the tests of the services that read them and for the contract of the port. A page and its
 * texts are put in by column name, as a table takes them, with the defaults of the table for the columns left out.
 */
final class InMemoryPageRows implements PageRows
{
    /** @var array<int, StoredPage> */
    private array $pages = [];

    /** @var array<int, array<string, StoredPageTexts>> by page, by locale */
    private array $texts = [];

    private int $lastId = 0;

    /**
     * @param array<string, int|string|null> $columns
     */
    public function store(array $columns = []): int
    {
        $id = ++$this->lastId;
        $this->pages[$id] = new StoredPage(
            $id,
            (int) ($columns['parent'] ?? 0),
            (int) ($columns['position'] ?? 0),
            (int) ($columns['visible'] ?? 1),
            (string) ($columns['page_type'] ?? 'default'),
            (int) ($columns['model'] ?? 0),
            self::text($columns['content_kind'] ?? null),
            (int) ($columns['title_band'] ?? 1),
            self::text($columns['fields'] ?? null),
            self::number($columns['image_id'] ?? null),
            self::number($columns['tag_id'] ?? null),
            self::date($columns['publish_at'] ?? null),
            self::date($columns['unpublish_at'] ?? null),
            self::date($columns['deleted_at'] ?? null),
            self::number($columns['created_by'] ?? null),
            self::number($columns['updated_by'] ?? null),
            self::date($columns['created_at'] ?? null),
            self::date($columns['updated_at'] ?? null),
        );

        return $id;
    }

    /**
     * @param array<string, int|string|null> $columns
     */
    public function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $this->texts[$pageId][$locale] = new StoredPageTexts(
            $locale,
            self::text($columns['title'] ?? null),
            self::text($columns['slug'] ?? null),
            self::text($columns['fixed_url'] ?? null),
            self::text($columns['chapo'] ?? null),
            self::text($columns['description'] ?? null),
            self::text($columns['meta_title'] ?? null),
            self::text($columns['meta_description'] ?? null),
            self::text($columns['og_title'] ?? null),
            self::text($columns['og_description'] ?? null),
            self::number($columns['og_image_id'] ?? null),
            self::text($columns['twitter_card'] ?? null),
            self::text($columns['canonical'] ?? null),
            (int) ($columns['noindex'] ?? 0),
            (int) ($columns['nofollow'] ?? 0),
            self::text($columns['translated_fields'] ?? null),
        );
    }

    /**
     * @return array<int, StoredPage> by id
     */
    public function all(): array
    {
        return $this->pages;
    }

    public function find(int $id): ?StoredPage
    {
        return $this->pages[$id] ?? null;
    }

    public function textsIn(int $id, string $locale): StoredPageTexts
    {
        return $this->texts[$id][$locale] ?? new StoredPageTexts($locale);
    }

    private static function text(int|string|null $value): ?string
    {
        return null === $value ? null : (string) $value;
    }

    private static function number(int|string|null $value): ?int
    {
        return null === $value ? null : (int) $value;
    }

    private static function date(int|string|null $value): ?\DateTimeImmutable
    {
        return null === $value ? null : StoredTime::read((string) $value);
    }
}

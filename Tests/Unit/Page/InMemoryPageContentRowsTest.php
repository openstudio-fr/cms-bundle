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

namespace OpenStudio\CmsBundle\Tests\Unit\Page;

use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageContentRowsContract;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageContentWritesContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageContentRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageRows;

final class InMemoryPageContentRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use PageContentRowsContract;
    use PageContentWritesContract;

    private InMemoryPageRows $pages;

    private InMemoryPageContentRows $rows;

    protected function setUp(): void
    {
        $this->pages = new InMemoryPageRows();
        $this->rows = new InMemoryPageContentRows($this->pages);
    }

    protected function contentRows(): PageContentRows
    {
        return $this->rows;
    }

    protected function storePage(array $columns = []): int
    {
        return $this->pages->store($columns);
    }

    protected function storedColumn(int $pageId, string $locale, string $column): ?string
    {
        $content = $this->rows->find($pageId, $locale);

        if (null === $content) {
            return null;
        }

        $date = static fn (?\DateTimeImmutable $date): ?string => $date?->format('Y-m-d H:i:s');

        return match ($column) {
            'created_at' => $date($content->createdAt),
            'updated_at' => $date($content->updatedAt),
            'published_at' => $date($content->publishedAt),
            default => throw new \LogicException($column),
        };
    }

    protected function storedRowCount(int $pageId): int
    {
        return \count($this->rows->locales($pageId));
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $this->rows->store($pageId, $locale, $columns);
    }
}

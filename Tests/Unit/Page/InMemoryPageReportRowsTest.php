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

use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use PHPUnit\Framework\TestCase;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageReportRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageContentRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageReportRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageRows;

final class InMemoryPageReportRowsTest extends TestCase
{
    use PageReportRowsContract;

    private InMemoryPageRows $rows;

    private InMemoryPageContentRows $contents;

    private InMemoryPageReportRows $reports;

    protected function setUp(): void
    {
        $this->rows = new InMemoryPageRows();
        $this->contents = new InMemoryPageContentRows($this->rows);
        $this->reports = new InMemoryPageReportRows($this->rows, $this->contents, new InMemoryLanguages([new Language('fr_FR', 'fr', 'Français')]));
    }

    protected function pageReportRows(): PageReportRows
    {
        return $this->reports;
    }

    protected function storePage(array $columns = []): int
    {
        return $this->rows->store($columns);
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $this->rows->storeTexts($pageId, $locale, $columns);
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $this->contents->store($pageId, $locale, $columns);
    }

    protected function defaultLocale(): string
    {
        return 'fr_FR';
    }
}

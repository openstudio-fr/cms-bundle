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

namespace OpenStudio\CmsBundle\Tests\Unit\Page\Head;

use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Page\Field\PageFields;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageHeadContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryHostValues;
use OpenStudio\CmsBundle\Tests\Support\InMemoryItemTemplateRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageAddresses;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageContentRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageListRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageTagRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageTypeRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageUrls;
use OpenStudio\CmsBundle\Tests\Support\InMemorySettingStore;
use PHPUnit\Framework\TestCase;

/**
 * The head of a page over the doubles of the ports.
 */
final class PageHeadsTest extends TestCase
{
    use PageHeadContract;

    private InMemoryPageRows $rows;

    private InMemoryPageContentRows $contents;

    private InMemoryPageAddresses $addresses;

    private InMemorySettingStore $store;

    protected function setUp(): void
    {
        $this->rows = new InMemoryPageRows();
        $this->contents = new InMemoryPageContentRows($this->rows);
        $this->addresses = new InMemoryPageAddresses();
        $this->store = new InMemorySettingStore();
    }

    protected function pageRows(): PageRows
    {
        return $this->rows;
    }

    protected function settingStore(): SettingStore
    {
        return $this->store;
    }

    protected function publishedPages(): PublishedPageRepository
    {
        // Only the reading of a page's reach is asked of it: the library is never opened.
        $library = (new \ReflectionClass(CmsMediaLibrary::class))->newInstanceWithoutConstructor();
        $fields = new PageFields(new PageTypeRepository(new InMemoryPageTypeRows(), $this->rows, new InMemoryPageListRows($this->rows, $this->contents), new InMemoryItemTemplateRows()));

        return new PublishedPageRepository($library, $fields, $this->pageUrlsFor(new InMemoryLanguages(), new InMemoryHostValues()), new InMemoryPageTagRows(), $this->rows, $this->contents);
    }

    protected function pageUrlsFor(Languages $languages, HostValues $host): PageUrls
    {
        return new InMemoryPageUrls($this->addresses, $languages, $host->siteUrl() ?: 'https://site.example');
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

    protected function writeAddress(int $pageId, string $locale, string $address): void
    {
        $this->addresses->write($pageId, $locale, $address);
    }
}

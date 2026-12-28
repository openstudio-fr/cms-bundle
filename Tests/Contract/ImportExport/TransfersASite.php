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

namespace OpenStudio\CmsBundle\Tests\Contract\ImportExport;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\ImportExport\ExportFormat;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\SiteExporter;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;

/**
 * What the contracts of the export and of the import share: the site a host gives them, and the gestures of the back
 * office they fill it with. The tables of the product bear the same names on both hosts, so what an import wrote is
 * read there; the addresses and the media library, which each host keeps its own way, are asked of it.
 */
trait TransfersASite
{
    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    abstract protected function serviceOfTheSite(string $class): object;

    /** The default language of the site. */
    abstract protected function localeOfTheSite(): string;

    /**
     * @return list<array<string, mixed>>
     */
    abstract protected function rowsOfTheSite(string $sql): array;

    abstract protected function writeOnTheSite(string $sql): void;

    /** Forgets every address of a page. */
    abstract protected function forgetTheAddresses(): void;

    /** The address of a page in a language, null for none. */
    abstract protected function addressOf(int $pageId, string $locale): ?string;

    /** The record of an image of the library that bears this file name. */
    abstract protected function anImageNamed(string $fileName): int;

    /** What a host keeps in memory of the rows deleted behind its back. */
    abstract protected function forgetWhatIsInMemory(): void;

    protected function emptyTheSite(): void
    {
        foreach (['cms_page_search', 'cms_page_revision', 'cms_page_content', 'cms_page_i18n', 'cms_page'] as $table) {
            $this->writeOnTheSite('DELETE FROM '.$table);
        }

        $this->forgetTheAddresses();
        $this->forgetWhatIsInMemory();
    }

    /**
     * What the export writes, read back as another site reads it: from its JSON.
     *
     * @return array<string, mixed>
     */
    protected function exportedSite(): array
    {
        return json_decode(json_encode($this->serviceOfTheSite(SiteExporter::class)->export(), \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $file a whole file, or the sections of one
     */
    protected function import(array $file, ImportOptions $options = new ImportOptions()): ImportReport
    {
        return $this->serviceOfTheSite(SiteImporter::class)->import(SiteDocument::fromArray([
            'format' => ExportFormat::NAME,
            'version' => ExportFormat::VERSION,
            'module_version' => '2.3.1',
            'locales' => [$this->localeOfTheSite()],
            ...$file,
        ]), $options);
    }

    protected function writtenPage(string $title, ?string $html = null, bool $published = true, PageForm $form = new PageForm()): int
    {
        $writer = $this->serviceOfTheSite(CmsPageWriter::class);
        $locale = $this->localeOfTheSite();
        $id = $writer->saveDraft(null, $locale, new PageDraft(title: $title), $form);
        $writer->saveContent($id, $locale, Document::richText($html ?? '<h2>'.$title.'</h2>'));

        if ($published) {
            $writer->publish($id, $locale);
        }

        return $id;
    }

    /**
     * The document of a page in a file, its markup as given.
     *
     * @return array<string, mixed>
     */
    protected function pageOfAFile(string $title, string $html, string $documentHtml = '<p>Bonjour</p>'): array
    {
        $document = Document::richText($documentHtml)->toJson();

        return [
            'uid' => 'page-'.md5($title),
            'parent' => null,
            'position' => 0,
            'visible' => true,
            'page_type' => 'default',
            'translations' => [$this->localeOfTheSite() => ['title' => $title, 'slug' => 'import-'.md5($title)]],
            'contents' => [$this->localeOfTheSite() => [
                'draft_document' => $document,
                'draft_html' => $html,
                'published_document' => $document,
                'published_html' => $html,
                'published_at' => '2026-10-01T00:00:00+00:00',
            ]],
        ];
    }

    /**
     * A page the table refuses, its title being too long: the import fails once the pages before it are written.
     *
     * @return array<string, mixed>
     */
    protected function pageThatFails(): array
    {
        return $this->pageOfAFile(str_repeat('Page en panne ', 30), '<p>Bonjour</p>');
    }

    protected function idOfThePage(string $title): int
    {
        $rows = $this->rowsOfTheSite(\sprintf("SELECT id FROM cms_page_i18n WHERE title = '%s' ORDER BY id DESC", $title));
        self::assertNotSame([], $rows, \sprintf('Page "%s" was imported.', $title));

        return (int) $rows[0]['id'];
    }

    /**
     * The row of the content of a page, as the table holds it.
     *
     * @return array<string, mixed>
     */
    protected function contentOf(string $title): array
    {
        $rows = $this->rowsOfTheSite(\sprintf("SELECT * FROM cms_page_content WHERE page_id = %d AND locale = '%s'", $this->idOfThePage($title), $this->localeOfTheSite()));
        self::assertCount(1, $rows, \sprintf('Page "%s" has a content.', $title));

        return $rows[0];
    }

    protected function assertWarned(ImportReport $report, string ...$fragments): void
    {
        foreach ($report->warnings() as $warning) {
            if ([] === array_filter($fragments, static fn (string $fragment): bool => !str_contains($warning, $fragment))) {
                $this->addToAssertionCount(1);

                return;
            }
        }

        self::fail(\sprintf("No warning names %s:\n%s", implode(' and ', $fragments), implode("\n", $report->warnings())));
    }

    protected function assertNotWarned(ImportReport $report, string $fragment): void
    {
        self::assertSame([], array_values(array_filter($report->warnings(), static fn (string $warning): bool => str_contains($warning, $fragment))));
    }
}

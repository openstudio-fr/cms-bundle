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

namespace OpenStudio\CmsBundle\ImportExport;

use OpenStudio\CmsBundle\Locale\TranslatableText;
use OpenStudio\CmsBundle\Media\Library\MediaTexts;
use OpenStudio\CmsBundle\Page\Document\PageDocumentText;

/**
 * A decoded export file, read as sections rather than as an array of arrays.
 *
 * Everything here is pure: an import that fails on a malformed file has to fail
 * before it has written anything, so the file is understood first and applied
 * second.
 */
final readonly class SiteDocument
{
    /** Characters of the title of an image or of a document. */
    private const int TITLE_LENGTH = 255;

    /**
     * @param array<string, mixed> $document
     */
    private function __construct(
        private array $document,
    ) {
    }

    /**
     * @throws UnreadableExportException on anything this module cannot read
     */
    public static function fromJson(string $json): self
    {
        try {
            $decoded = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new UnreadableExportException(TranslatableText::of('This file is not valid JSON: %s', $exception->getMessage()), $exception);
        }

        if (!\is_array($decoded)) {
            throw UnreadableExportException::because('This file does not contain a JSON object.');
        }

        ExportFormat::assertReadable($decoded);

        return new self($decoded);
    }

    /**
     * @param array<string, mixed> $document
     */
    public static function fromArray(array $document): self
    {
        ExportFormat::assertReadable($document);

        return new self($document);
    }

    /**
     * @return list<string>
     */
    public function locales(): array
    {
        return array_values(array_filter(
            array_map(strval(...), $this->section('locales')),
            static fn (string $locale): bool => '' !== $locale,
        ));
    }

    /**
     * The pages, parents before children.
     *
     * A page whose parent is not in the file becomes a root page instead of
     * being dropped: exporting a branch of the tree and importing it elsewhere
     * is a legitimate thing to do, and losing pages silently is not an
     * acceptable answer to it. Whoever imports is told, through the report.
     *
     * @return list<array<string, mixed>>
     */
    public function pages(): array
    {
        $pages = [];

        foreach ($this->section('pages') as $page) {
            if (!\is_array($page) || !isset($page['uid'])) {
                continue;
            }

            $pages[(string) $page['uid']] = $page;
        }

        return $this->parentsFirst($pages);
    }

    /**
     * Pages whose parent is missing from the file, and which are therefore
     * imported at the root of the tree.
     *
     * @return list<string>
     */
    public function reparentedPages(): array
    {
        $known = [];

        foreach ($this->section('pages') as $page) {
            if (\is_array($page) && isset($page['uid'])) {
                $known[(string) $page['uid']] = true;
            }
        }

        $orphans = [];

        foreach ($this->section('pages') as $page) {
            if (!\is_array($page)) {
                continue;
            }

            $parent = $page['parent'] ?? null;

            if (null !== $parent && !isset($known[(string) $parent])) {
                $orphans[] = (string) ($page['uid'] ?? '');
            }
        }

        return $orphans;
    }

    /**
     * The blocks a file written before they were removed carries, read only
     * to say they were left out.
     *
     * @return list<array<string, mixed>>
     */
    public function blocks(): array
    {
        return $this->rowsOf('blocks');
    }

    /**
     * The page types the file describes as templates. Files written before
     * 2.0.0 carry none.
     *
     * @return list<array<string, mixed>>
     */
    public function pageTypes(): array
    {
        return $this->rowsOf('page_types');
    }

    /**
     * The components the site made in the back office.
     *
     * @return list<array<string, mixed>>
     */
    public function components(): array
    {
        return $this->rowsOf('components');
    }

    /**
     * The documents of the catalogue items, each with the key its item is
     * found by on this site. A file written before 2.1.0 has none.
     *
     * @return list<array<string, mixed>>
     */
    public function catalogueContents(): array
    {
        return $this->rowsOf('catalogue_contents');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function menus(): array
    {
        return $this->rowsOf('menus');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forms(): array
    {
        return $this->rowsOf('forms');
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $settings = $this->document['settings'] ?? [];

        return \is_array($settings) ? $settings : [];
    }

    /**
     * The colours and the typography the site chose in the place of its theme, by CSS variable; null when the file says
     * nothing of them.
     *
     * @return ?array<array-key, mixed>
     */
    public function styles(): ?array
    {
        $styles = $this->settings()['styles'] ?? null;

        return \is_array($styles) ? $styles : null;
    }

    /**
     * The uploaded fonts of an archive, by the name they have in the styles.
     *
     * @return array<string, array{path: string, sha256: string}>
     */
    public function fonts(): array
    {
        $fonts = [];

        foreach ($this->rowsOf('fonts') as $row) {
            $sha256 = self::sha256($row['sha256'] ?? null);

            if (\is_string($row['name'] ?? null) && \is_string($row['file'] ?? null) && null !== $sha256) {
                $fonts[$row['name']] = ['path' => $row['file'], 'sha256' => $sha256];
            }
        }

        return $fonts;
    }

    /**
     * The images the exported content points at, by library id.
     *
     * @return array<int, string> file name, keyed by the id it had on the site that exported
     */
    public function media(): array
    {
        $media = [];

        foreach ($this->section('media') as $entry) {
            if (\is_array($entry) && isset($entry['id'], $entry['file_name'])) {
                $media[(int) $entry['id']] = (string) $entry['file_name'];
            }
        }

        return $media;
    }

    /**
     * The same images, with what a file written since the archives says of each: its content, its texts, and where the
     * archive holds it.
     *
     * @return list<MediaEntry>
     */
    public function mediaEntries(): array
    {
        $entries = [];

        foreach ($this->rowsOf('media') as $row) {
            if (!isset($row['id'], $row['file_name'])) {
                continue;
            }

            $texts = [];

            foreach (self::translationsOf($row) as $locale => $values) {
                $texts[$locale] = new MediaTexts(self::text($values['title'] ?? null, self::TITLE_LENGTH), self::text($values['alt'] ?? null), self::text($values['caption'] ?? null));
            }

            $entries[] = new MediaEntry(
                (int) $row['id'],
                (string) $row['file_name'],
                \is_string($row['file'] ?? null) ? $row['file'] : null,
                self::sha256($row['sha256'] ?? null),
                true === ($row['decorative'] ?? false),
                $texts,
            );
        }

        return $entries;
    }

    /**
     * The documents attached to a page of the file, in their order; null when the file says nothing of them, which leaves
     * those of the page here alone.
     *
     * @param array<string, mixed> $page
     *
     * @return ?list<DocumentEntry>
     */
    public static function documentsOf(array $page): ?array
    {
        if (!\is_array($page['documents'] ?? null)) {
            return null;
        }

        $entries = [];

        foreach ($page['documents'] as $row) {
            if (!\is_array($row) || !\is_string($row['name'] ?? null)) {
                continue;
            }

            $texts = [];

            foreach (self::translationsOf($row) as $locale => $values) {
                $texts[$locale] = new PageDocumentText(self::text($values['title'] ?? null, self::TITLE_LENGTH), self::text($values['description'] ?? null));
            }

            $entries[] = new DocumentEntry(
                $row['name'],
                \is_string($row['file'] ?? null) ? $row['file'] : '',
                self::sha256($row['sha256'] ?? null) ?? '',
                (int) ($row['position'] ?? 0),
                $texts,
            );
        }

        usort($entries, static fn (DocumentEntry $one, DocumentEntry $other): int => $one->position <=> $other->position);

        return $entries;
    }

    public function generatedAt(): ?string
    {
        $value = $this->document['generated_at'] ?? null;

        return \is_string($value) ? $value : null;
    }

    public function moduleVersion(): ?string
    {
        $value = $this->document['module_version'] ?? null;

        return \is_string($value) ? $value : null;
    }

    /**
     * The version of the file format, checked readable when the document was
     * built.
     */
    public function formatVersion(): int
    {
        return (int) ($this->document['version'] ?? 0);
    }

    /**
     * Whether the contents of pages in this file are documents this
     * module can read, rather than the markup of the former editor.
     */
    public function carriesDocuments(): bool
    {
        return $this->formatVersion() >= ExportFormat::FIRST_VERSION_WITH_DOCUMENTS;
    }

    /**
     * The texts of a file by language. Another key than a locale has no column to go to.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, array<mixed>>
     */
    private static function translationsOf(array $row): array
    {
        $translations = [];

        foreach (\is_array($row['translations'] ?? null) ? $row['translations'] : [] as $locale => $values) {
            if (\is_array($values) && 1 === preg_match('/^[a-z]{2}_[A-Z]{2}$/D', (string) $locale)) {
                $translations[(string) $locale] = $values;
            }
        }

        return $translations;
    }

    private static function text(mixed $value, ?int $length = null): ?string
    {
        return \is_string($value) && '' !== trim($value) ? mb_substr($value, 0, $length) : null;
    }

    private static function sha256(mixed $value): ?string
    {
        return \is_string($value) && 1 === preg_match('/^[0-9a-f]{64}$/D', $value) ? $value : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rowsOf(string $section): array
    {
        $rows = [];

        foreach ($this->section($section) as $row) {
            if (\is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @return array<mixed>
     */
    private function section(string $name): array
    {
        $section = $this->document[$name] ?? [];

        return \is_array($section) ? $section : [];
    }

    /**
     * @param array<string, array<string, mixed>> $pages
     *
     * @return list<array<string, mixed>>
     */
    private function parentsFirst(array $pages): array
    {
        $ordered = [];
        $placed = [];
        $remaining = $pages;

        // A page joins the list once its parent has, so a whole branch is
        // created with real parent ids and never with a placeholder.
        while ([] !== $remaining) {
            $progressed = false;

            foreach ($remaining as $uid => $page) {
                $parent = $page['parent'] ?? null;
                $parentUid = null === $parent ? null : (string) $parent;

                if (null !== $parentUid && isset($pages[$parentUid]) && !isset($placed[$parentUid])) {
                    continue;
                }

                $ordered[] = $page;
                $placed[$uid] = true;
                unset($remaining[$uid]);
                $progressed = true;
            }

            // Pages pointing at each other as parents: nothing else can be
            // placed, and they are appended as roots rather than dropped.
            if (!$progressed) {
                foreach ($remaining as $page) {
                    $ordered[] = $page;
                }

                break;
            }
        }

        return $ordered;
    }
}

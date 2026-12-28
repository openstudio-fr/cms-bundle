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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\InvalidDocumentException;
use OpenStudio\CmsBundle\Content\Prop;
use OpenStudio\CmsBundle\Content\PropType;
use OpenStudio\CmsBundle\Content\SectionCatalog;

/**
 * The images and videos a document holds by their id.
 *
 * The markup of a page names an image by its address, which `MediaReferences`
 * reads and rewrites. The document it was drawn from names it by its id alone
 * (`"image": 12`): only the schema of the component tells that number from any
 * other. A section whose component is not in the catalogue is left as it is.
 */
final readonly class DocumentMedia
{
    public function __construct(private SectionCatalog $catalog)
    {
    }

    /**
     * Every library id the props of a stored document hold.
     *
     * @return list<int>
     */
    public function idsIn(?string $json): array
    {
        try {
            $document = Document::fromJson($json);
        } catch (InvalidDocumentException) {
            return [];
        }

        $ids = [];

        foreach ($document->sections ?? [] as $section) {
            $ids = [...$ids, ...self::idsOfValues($this->propsOf($section->component), $section->props)];
        }

        return array_values(array_unique($ids));
    }

    /**
     * The document pointed at the images of this site. An image it does not
     * have is emptied: its id would show whatever picture has that number here.
     *
     * @param array<int, int> $map id in the file, id here
     *
     * @return array{Document, list<int>} the document, and the ids emptied
     */
    public function remap(Document $document, array $map): array
    {
        $sections = [];
        $missing = [];

        foreach ($document->sections as $section) {
            [$props, $emptied] = self::remapValues($this->propsOf($section->component), $section->props, $map);
            $sections[] = $section->withProps($props);
            $missing = [...$missing, ...$emptied];
        }

        return [new Document($sections), array_values(array_unique($missing))];
    }

    /**
     * @param list<Prop>           $props
     * @param array<string, mixed> $values
     *
     * @return list<int>
     */
    public static function idsOfValues(array $props, array $values): array
    {
        $ids = [];

        self::walk($props, $values, static function (int $id) use (&$ids): int {
            $ids[$id] = $id;

            return $id;
        });

        return array_values($ids);
    }

    /**
     * @param list<Prop>           $props
     * @param array<string, mixed> $values
     * @param array<int, int>      $map
     *
     * @return array{array<string, mixed>, list<int>} the values, and the ids emptied
     */
    public static function remapValues(array $props, array $values, array $map): array
    {
        $missing = [];

        $remapped = self::walk($props, $values, static function (int $id) use ($map, &$missing): ?int {
            if (!isset($map[$id])) {
                $missing[$id] = $id;
            }

            return $map[$id] ?? null;
        });

        return [$remapped, array_values($missing)];
    }

    /**
     * @return list<Prop>
     */
    private function propsOf(string $component): array
    {
        return $this->catalog->find($component)?->schema()->props ?? [];
    }

    /**
     * The values with each id of an image or a video replaced by what the visitor gives.
     *
     * @param list<Prop>              $props
     * @param array<array-key, mixed> $values
     * @param \Closure(int): ?int     $visit
     *
     * @return array<array-key, mixed>
     */
    private static function walk(array $props, array $values, \Closure $visit): array
    {
        foreach ($props as $prop) {
            $value = $values[$prop->name] ?? null;

            if (\in_array($prop->type, [PropType::Image, PropType::Video], true) && \is_int($value) && $value > 0) {
                $values[$prop->name] = $visit($value);
            }

            if (PropType::Items === $prop->type && \is_array($value)) {
                $values[$prop->name] = self::walkRows($prop, $value, $visit);
            }
        }

        return $values;
    }

    /**
     * @param array<array-key, mixed> $rows
     * @param \Closure(int): ?int     $visit
     *
     * @return array<array-key, mixed>
     */
    private static function walkRows(Prop $prop, array $rows, \Closure $visit): array
    {
        if (!$prop->scalarItems) {
            return array_map(static fn (mixed $row): mixed => \is_array($row) ? self::walk($prop->items, $row, $visit) : $row, $rows);
        }

        // A scalar row is the value itself: one left with nothing is no row.
        $kept = array_map(static fn (mixed $row): mixed => self::walk($prop->items, ['value' => $row], $visit)['value'], $rows);

        return array_values(array_filter($kept, static fn (mixed $row): bool => null !== $row));
    }
}

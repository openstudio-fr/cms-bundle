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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemFields;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemTemplate;
use OpenStudio\CmsBundle\Page\Field\WrittenFields;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The page template of each catalogue item, in memory, for the unit tests.
 */
final class InMemoryItemTemplateRows implements ItemTemplateRows
{
    /** @var array<string, array{link: StoredItemTemplate, dates: array{string, string}}> */
    private array $links = [];

    /** @var array<string, array{?string, ?string}> the shared values by item, draft then online */
    private array $shared = [];

    /** @var array<string, array<string, array{?string, ?string}>> the values of each language by item, draft then online */
    private array $translated = [];

    /**
     * @return array{string, string}|null
     */
    public function dates(string $itemType, int $itemId): ?array
    {
        return $this->links[self::key($itemType, $itemId)]['dates'] ?? null;
    }

    public function pageTypeOf(string $itemType, int $itemId): ?string
    {
        return ($this->links[self::key($itemType, $itemId)]['link'] ?? null)?->pageType;
    }

    public function all(): array
    {
        $links = array_column(array_values($this->links), 'link');
        usort($links, static fn (StoredItemTemplate $one, StoredItemTemplate $other): int => [$one->itemType, $one->itemId] <=> [$other->itemType, $other->itemId]);

        return $links;
    }

    public function countsByPageType(): array
    {
        $counts = array_count_values(array_map(static fn (StoredItemTemplate $link): string => $link->pageType, $this->all()));
        ksort($counts);

        return $counts;
    }

    public function assign(string $itemType, int $itemId, string $pageType): void
    {
        if ($pageType === $this->pageTypeOf($itemType, $itemId)) {
            return;
        }

        $now = StoredTime::now();
        $this->links[self::key($itemType, $itemId)] = [
            'link' => new StoredItemTemplate($itemType, $itemId, $pageType),
            'dates' => [$this->dates($itemType, $itemId)[0] ?? $now, $now],
        ];
    }

    public function removeOfItem(string $itemType, int $itemId): void
    {
        $key = self::key($itemType, $itemId);
        unset($this->links[$key], $this->shared[$key], $this->translated[$key]);
    }

    public function fieldsOf(string $itemType, int $itemId, string $locale): ?StoredItemFields
    {
        $key = self::key($itemType, $itemId);

        if (!isset($this->links[$key])) {
            return null;
        }

        [$draft, $online] = $this->shared[$key] ?? [null, null];
        [$draftTranslated, $onlineTranslated] = $this->translated[$key][$locale] ?? [null, null];

        return new StoredItemFields($draft, $draftTranslated, $online, $onlineTranslated);
    }

    public function fieldLocales(string $itemType, int $itemId): array
    {
        $locales = array_keys($this->translated[self::key($itemType, $itemId)] ?? []);
        sort($locales);

        return $locales;
    }

    public function saveDraftFields(string $itemType, int $itemId, string $locale, WrittenFields $fields): void
    {
        $held = $this->fieldsOf($itemType, $itemId, $locale) ?? new StoredItemFields();

        $this->overwriteFields($itemType, $itemId, $locale, new StoredItemFields($fields->fields, $fields->translatedFields, $held->fields, $held->translatedFields));
    }

    public function publishFields(string $itemType, int $itemId, string $locale): void
    {
        $held = $this->fieldsOf($itemType, $itemId, $locale);

        if (null !== $held) {
            $this->overwriteFields($itemType, $itemId, $locale, new StoredItemFields($held->draftFields, $held->draftTranslatedFields, $held->draftFields, $held->draftTranslatedFields));
        }
    }

    public function overwriteFields(string $itemType, int $itemId, string $locale, StoredItemFields $fields): void
    {
        $key = self::key($itemType, $itemId);

        if (!isset($this->links[$key])) {
            throw new \LogicException(\sprintf('The %s #%d follows no page template: it holds no value.', $itemType, $itemId));
        }

        $this->shared[$key] = [$fields->draftFields, $fields->fields];

        if (isset($this->translated[$key][$locale]) || null !== $fields->draftTranslatedFields || null !== $fields->translatedFields) {
            $this->translated[$key][$locale] = [$fields->draftTranslatedFields, $fields->translatedFields];
        }
    }

    private static function key(string $itemType, int $itemId): string
    {
        return $itemType.'-'.$itemId;
    }
}

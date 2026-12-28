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

namespace OpenStudio\CmsBundle\Catalogue;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemFields;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Page\Field\FieldDefinitions;
use OpenStudio\CmsBundle\Page\Field\InvalidFieldsException;
use OpenStudio\CmsBundle\Page\Field\PageFields;
use OpenStudio\CmsBundle\Storage\Transactions;

/**
 * The values a catalogue item holds for the fields of the page template it follows. They are read and checked as the
 * ones of a page (`PageFields`), but wait for the publication: saving writes the draft, publishing a language puts online
 * its values and the ones shared by the languages, and a language that is not online shows none.
 */
final readonly class ItemFields
{
    public function __construct(
        private ItemTemplates $templates,
        private ItemTemplateRows $rows,
        private ItemContentRows $contents,
        private PageFields $pageFields,
        private Transactions $transactions,
        private ActivityLog $activityLog,
    ) {
    }

    public function of(CatalogueItemType $type, int $id, string $locale): ItemFieldValues
    {
        $definitions = $this->templates->of($type, $id)?->fields() ?? FieldDefinitions::none();

        if ($definitions->isEmpty()) {
            return ItemFieldValues::none();
        }

        $stored = $this->rows->fieldsOf($type->value, $id, $locale) ?? new StoredItemFields();

        return new ItemFieldValues(
            $definitions,
            PageFields::normalized($definitions, $stored->draftFields, $stored->draftTranslatedFields),
            PageFields::normalized($definitions, $stored->fields, $stored->translatedFields),
        );
    }

    /**
     * What a visitor may be shown in this language: nothing while its content is not online.
     *
     * @return array<string, int|float|string|bool|null>
     */
    public function online(CatalogueItemType $type, int $id, string $locale): array
    {
        return null === $this->contents->find(new ContentKey($type->value, $id, $locale))?->publishedAt ? [] : $this->of($type, $id, $locale)->published;
    }

    /**
     * Sets values of the draft in this language, the others kept.
     *
     * @param array<mixed> $values
     *
     * @throws InvalidFieldsException when a value is not one its field takes
     */
    public function saveDraft(CatalogueItemType $type, int $id, string $locale, array $values): void
    {
        $this->transactions->run(function () use ($type, $id, $locale, $values): void {
            $code = $this->templates->of($type, $id)->code ?? throw new \LogicException(\sprintf('The %s #%d follows no page template: it has no field to fill in.', $type->value, $id));
            $stored = $this->rows->fieldsOf($type->value, $id, $locale) ?? new StoredItemFields();
            $this->rows->saveDraftFields($type->value, $id, $locale, $this->pageFields->merged($code, $stored->draftFields, $stored->draftTranslatedFields, $locale, $values));

            $this->transactions->afterCommit(fn () => $this->activityLog->record('UPDATE', $id, \sprintf('Fields of the %s #%d written in %s', $type->value, $id, $locale)));
        });
    }

    /** Part of the publication of the content in this language, and of its transaction. */
    public function publish(CatalogueItemType $type, int $id, string $locale): void
    {
        $this->rows->publishFields($type->value, $id, $locale);
    }
}

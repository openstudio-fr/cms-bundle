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

namespace OpenStudio\CmsBundle\Generation\Component;

use OpenStudio\CmsBundle\Content\PickedRecord;
use OpenStudio\CmsBundle\Content\Prop;
use OpenStudio\CmsBundle\Content\PropSchema;
use OpenStudio\CmsBundle\Content\PropType;
use OpenStudio\CmsBundle\Form\Admin\CmsFormRepository;
use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuRepository;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenu;

/**
 * The records of the shop a `reference` of the sample of a component may
 * name: a few of each kind an editor picks from, so the example shows real
 * products rather than an empty band, and the message stays short. The
 * products, categories and folders shown on the site, the most recent first;
 * the forms not deleted and the shared menus, by code. The records of the
 * catalogue are the host's (CatalogueSamples): none where it sells nothing.
 */
final readonly class SampleRecords
{
    public const array LIMITS = [
        PickedRecord::Product->value => 8,
        PickedRecord::Category->value => 4,
        PickedRecord::Folder->value => 4,
        PickedRecord::Form->value => 3,
        PickedRecord::Menu->value => 3,
    ];

    public function __construct(
        private Languages $languages,
        private CmsFormRepository $forms,
        private CmsMenuRepository $menus,
        private CatalogueSamples $catalogue,
    ) {
    }

    /**
     * Products, categories, folders, forms, then menus.
     *
     * @return list<SampleRecord>
     */
    public function offered(string $locale): array
    {
        $languages = array_values(array_unique([$locale, $this->languages->default()->locale]));
        $records = [];

        foreach (PickedRecord::cases() as $record) {
            if (PickedRecord::Form !== $record && PickedRecord::Menu !== $record) {
                array_push($records, ...$this->catalogue->offered($record, self::LIMITS[$record->value], $languages));

                continue;
            }

            foreach ($this->find($record) as $model) {
                $name = $this->nameOf($model, $languages);

                if ('' === $name) {
                    $name = $model->code;
                }

                $records[] = new SampleRecord($record, $model->id, $name);
            }
        }

        return $records;
    }

    /**
     * What the sample names that the shop does not show: an id the model made
     * up draws an empty band, so the component goes back for correction.
     *
     * @param array<string, mixed> $sample normalised by its props
     *
     * @return list<string>
     */
    public function unknown(PropSchema $schema, array $sample): array
    {
        /** @var array<string, array<string, int>> $named where => id, by kind of record */
        $named = [];

        foreach ($schema->props as $prop) {
            if (PropType::Reference === $prop->type && \is_int($sample[$prop->name] ?? null)) {
                $named[(string) $prop->record][\sprintf('"%s"', $prop->name)] = $sample[$prop->name];
            }

            if (PropType::Items !== $prop->type || !\is_array($sample[$prop->name] ?? null)) {
                continue;
            }

            foreach (array_values($sample[$prop->name]) as $index => $row) {
                foreach (array_filter($prop->items, static fn (Prop $item): bool => PropType::Reference === $item->type) as $item) {
                    $value = \is_array($row) ? ($row[$item->name] ?? null) : null;

                    if (\is_int($value) && $value > 0) {
                        $named[(string) $item->record][\sprintf('"%s" of row %d of "%s"', $item->name, $index + 1, $prop->name)] = $value;
                    }
                }
            }
        }

        $problems = [];

        foreach ($named as $kind => $ids) {
            $record = PickedRecord::tryFrom($kind);
            $shown = null === $record ? [] : $this->shown($record, array_values(array_unique($ids)));

            foreach ($ids as $where => $id) {
                if (!\in_array($id, $shown, true)) {
                    $problems[] = \sprintf('The sample: %s names %s %d, which the shop does not show. Take the id of one the message lists under "Records of the shop for the sample".', $where, $kind, $id);
                }
            }
        }

        return $problems;
    }

    /**
     * @return list<StoredForm>|list<StoredMenu>
     */
    private function find(PickedRecord $record): array
    {
        $limit = self::LIMITS[$record->value];

        return PickedRecord::Form === $record ? \array_slice($this->forms->liveForms(), 0, $limit) : \array_slice($this->menus->sharedMenus(), 0, $limit);
    }

    /**
     * Which of the ids name a record the list could have offered.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function shown(PickedRecord $record, array $ids): array
    {
        return match ($record) {
            PickedRecord::Form => array_map(static fn (StoredForm $form): int => $form->id, $this->forms->liveForms()),
            PickedRecord::Menu => array_map(static fn (StoredMenu $menu): int => $menu->id, $this->menus->sharedMenus()),
            default => $this->catalogue->shown($record, $ids),
        };
    }

    /**
     * The title in the language of the sample, then in the default language
     * of the shop.
     *
     * @param list<string> $languages
     */
    private function nameOf(StoredForm|StoredMenu $model, array $languages): string
    {
        foreach ($languages as $language) {
            $title = $model instanceof StoredMenu ? trim((string) $model->titleIn($language)) : trim((string) $model->textIn($language)->title);

            if ('' !== $title) {
                return $title;
            }
        }

        return '';
    }
}

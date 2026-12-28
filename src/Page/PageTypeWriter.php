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

namespace OpenStudio\CmsBundle\Page;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Locale\TranslatableText;
use OpenStudio\CmsBundle\Page\Document\PageDocumentWriter;
use OpenStudio\CmsBundle\Page\Field\FieldDefinitions;
use OpenStudio\CmsBundle\Page\Field\InvalidFieldsException;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageTypeDescription;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Storage\Transactions;

/**
 * Every change to the page types goes through here, with the rules that keep
 * a page from ending up with a type the site does not have. The rows are
 * written through PageTypeRows, inside the unit of work of the host.
 */
final readonly class PageTypeWriter
{
    public function __construct(
        private PageTypeRepository $types,
        private ActivityLog $activityLog,
        private PageDocumentWriter $documents,
        private PageAddresses $addresses,
        private PageTypeRows $rows,
        private PageRows $pages,
        private Transactions $transactions,
    ) {
    }

    /**
     * Adds a type unless the site has it already.
     *
     * @throws \InvalidArgumentException when the code is not a valid one
     */
    public function add(string $code): void
    {
        if (!PageTypeCode::isValid($code)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a valid page type code.', $code));
        }

        $id = $this->rows->add($code);

        if (null === $id) {
            return;
        }

        $this->log('CREATE', $id, \sprintf('Page type "%s" added', $code));
    }

    /**
     * @throws \LogicException        for a type the site always keeps, or a code that is not one
     * @throws PageTypeInUseException when a page, binned or not, or an item of the shop still has the type
     */
    public function delete(string $code): void
    {
        if (!PageTypeCode::isValid($code) || !PageTypeCode::isDeletable($code)) {
            throw new \LogicException(\sprintf('The page type "%s" cannot be deleted.', $code));
        }

        $pages = $this->types->countPagesOfType($code);

        $items = $this->types->itemCountsByType()[$code] ?? 0;

        if (0 < $pages || 0 < $items) {
            throw new PageTypeInUseException($code, $pages, $items);
        }

        $this->transactions->run(function () use ($code): void {
            $files = [];
            $ofOtherViews = 0;

            // The model goes with its type, binned or not: it is the demo of
            // the type, and a page of a type the site no longer has.
            foreach ($this->pages->modelsOf($code) as $modelId) {
                $ofOtherViews += $this->addresses->removeOfPages([$modelId])->ofOtherViews;

                // The rows of its documents cascade, their files do not: they
                // are removed once the deletion is committed.
                array_push($files, ...$this->documents->filesOf($modelId));

                $this->pages->purge([$modelId]);
            }

            $this->rows->delete($code);

            $this->transactions->afterCommit(function () use ($files, $code, $ofOtherViews): void {
                $this->documents->deleteFiles($files);

                $this->activityLog->record('DELETE', 0, \sprintf('Page type "%s" deleted%s', $code, (new RemovedAddresses(0, $ofOtherViews))->logNote()), CmsResources::SETTINGS);
            });
        });
    }

    /**
     * Describes the type as a template: its name and description in this
     * language, the brief of its pages and the instructions they are written
     * by, and its fields when they are given. The default type gets its row here the first time it is
     * described.
     *
     * @throws \InvalidArgumentException when the code is not a valid one
     */
    public function describe(
        string $code,
        string $locale,
        ?string $title,
        ?string $description,
        ?Brief $brief,
        ?FieldDefinitions $fields = null,
        ?string $instructions = null,
    ): void {
        if (!PageTypeCode::isValid($code)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a valid page type code.', $code));
        }

        $id = $this->rows->describe(
            $code,
            $locale,
            self::blankToNull($title),
            self::blankToNull($description),
            new PageTypeDescription($brief?->text, $brief?->tone, $brief?->audience, self::blankToNull($instructions), $fields?->toJson()),
        );

        $this->log('UPDATE', $id, \sprintf('Page type "%s" described', $code));
    }

    /**
     * @throws \InvalidArgumentException when the code is not a valid one
     */
    public function applyTo(string $code, PageTypeTargets $targets): void
    {
        if (!PageTypeCode::isValid($code)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a valid page type code.', $code));
        }

        $id = $this->rows->writeAppliesTo($code, $targets->toJson());
        $this->log('UPDATE', $id, \sprintf('Page type "%s" applies to: %s', $code, implode(', ', $targets->toArray())));
    }

    /**
     * Adds a field to the type, or changes the one named `$existingCode`,
     * its label written for this language and the others kept. The code of
     * a field never changes: it is what the pages hold their values under.
     *
     * @param array<string, mixed> $field code, kind, label, unit, choices, translated, required, min, max
     *
     * @throws InvalidFieldsException when the field is not one, or its code is taken
     */
    public function saveField(string $code, ?string $existingCode, string $locale, array $field): void
    {
        $fields = $this->types->details($code)->fields()->toArray();
        $index = null;

        foreach ($fields as $position => $definition) {
            if ($definition['code'] === $existingCode) {
                $index = $position;
            }
        }

        $labels = null === $index ? [] : ($fields[$index]['labels'] ?? []);
        $labels[$locale] = (string) ($field['label'] ?? '');

        $definition = [
            ...$field,
            'code' => null === $index ? (string) ($field['code'] ?? '') : (string) $existingCode,
            'labels' => array_filter($labels, static fn (string $label): bool => '' !== trim($label)),
        ];
        unset($definition['label']);

        if (null === $index) {
            foreach ($fields as $existing) {
                if ($existing['code'] === $definition['code']) {
                    throw InvalidFieldsException::because([TranslatableText::of('The type has a field "%s" already.', (string) $definition['code'])]);
                }
            }

            $fields[] = $definition;
        } else {
            $fields[$index] = $definition;
        }

        $this->writeFields($code, FieldDefinitions::fromArray($fields));
    }

    /**
     * Takes a field out of the type. The values pages hold for it are no
     * longer read, and go at the next save of each page.
     */
    public function deleteField(string $code, string $fieldCode): void
    {
        $fields = array_values(array_filter(
            $this->types->details($code)->fields()->toArray(),
            static fn (array $field): bool => $field['code'] !== $fieldCode,
        ));

        $this->writeFields($code, FieldDefinitions::fromArray($fields));
    }

    public function moveField(string $code, string $fieldCode, int $direction): void
    {
        $fields = $this->types->details($code)->fields()->toArray();
        $codes = array_column($fields, 'code');
        $index = array_search($fieldCode, $codes, true);
        $target = false === $index ? -1 : $index + ($direction < 0 ? -1 : 1);

        if (false === $index || $target < 0 || $target >= \count($fields)) {
            return;
        }

        [$fields[$index], $fields[$target]] = [$fields[$target], $fields[$index]];

        $this->writeFields($code, FieldDefinitions::fromArray($fields));
    }

    private function writeFields(string $code, FieldDefinitions $fields): void
    {
        $id = $this->rows->writeFields($code, $fields->toJson());

        $this->log('UPDATE', $id, \sprintf('Fields of the page type "%s" changed', $code));
    }

    /** Once what is written is there to stay: a type described by an import that is rolled back leaves no line. */
    private function log(string $action, int $id, string $message): void
    {
        $this->transactions->afterCommit(fn () => $this->activityLog->record($action, $id, $message, CmsResources::SETTINGS));
    }

    private static function blankToNull(?string $value): ?string
    {
        return null === $value || '' === trim($value) ? null : trim($value);
    }
}

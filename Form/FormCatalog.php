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

namespace TheliaCMS\Form;

use OpenStudio\CmsBundle\Address\PublicPageUrls;
use OpenStudio\CmsBundle\Form\Field;
use OpenStudio\CmsBundle\Form\FieldChoices;
use OpenStudio\CmsBundle\Form\FieldOptions;
use OpenStudio\CmsBundle\Form\FieldType;
use OpenStudio\CmsBundle\Form\FormDefinition;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use OpenStudio\CmsBundle\Form\Storage\StoredFormField;
use TheliaCMS\Page\PublishedPageRepository;

/**
 * Reads a form out of the database and hands back what a page needs to show it
 * in one language.
 *
 * The same resolution serves the front office and the preview in the editor, so
 * an author sets a block up against exactly what visitors will get.
 */
final readonly class FormCatalog
{
    public function __construct(
        private PublishedPageRepository $pages,
        private CountryChoices $countries,
        private PublicPageUrls $urls,
        private FormRows $rows,
    ) {
    }

    public function find(int $id, string $locale): ?FormDefinition
    {
        $form = $this->rows->liveForm($id);

        return null === $form ? null : $this->definitionOf($form, $locale);
    }

    public function findByCode(string $code, string $locale): ?FormDefinition
    {
        $form = $this->rows->liveFormByCode($code);

        return null === $form ? null : $this->definitionOf($form, $locale);
    }

    /**
     * The record itself, for the code that has to read what a page must never
     * see: the recipients, the retention, whether submissions are stored.
     */
    public function record(string $code): ?StoredForm
    {
        return $this->rows->liveFormByCode($code);
    }

    public function definitionOf(StoredForm $form, string $locale): FormDefinition
    {
        $texts = $form->textIn($locale);

        return new FormDefinition(
            id: $form->id,
            code: $form->code,
            title: (string) $texts->title,
            description: (string) $texts->description,
            submitLabel: (string) $texts->submitLabel,
            successMessage: (string) $texts->successMessage,
            legalNotice: (string) $texts->legalNotice,
            privacyPolicyUrl: $this->privacyPolicyUrl($form, $locale),
            fields: $this->fieldsOf($form, $locale),
        );
    }

    /**
     * @return list<Field>
     */
    public function fieldsOf(StoredForm $form, string $locale): array
    {
        return array_map(fn (StoredFormField $row): Field => $this->fieldOf($row, $locale), $this->rows->fields($form->id));
    }

    public function fieldOf(StoredFormField $row, string $locale): Field
    {
        $type = FieldType::fromStorage($row->type);
        $options = FieldOptions::decode($row->options);
        $texts = $row->textIn($locale);

        return new Field(
            name: $row->name,
            type: $type,
            label: (string) $texts->label,
            required: $row->required,
            placeholder: (string) $texts->placeholder,
            help: (string) $texts->help,
            choices: $this->choicesOf($type, $row, $locale),
            rows: $options->rows,
        );
    }

    /**
     * @return list<string>
     */
    private function choicesOf(FieldType $type, StoredFormField $row, string $locale): array
    {
        if (FieldType::Country === $type) {
            return $this->countries->forLocale($locale);
        }

        return $type->hasChoices() ? FieldChoices::parse($row->textIn($locale)->choices) : [];
    }

    /**
     * Address of the page the legal notice links to, when that page is online
     * in this language.
     *
     * `Model::getUrl()` is not used: it dereferences the URL singleton, which
     * does not exist outside an HTTP request, and a form is also rendered from
     * a command.
     */
    private function privacyPolicyUrl(StoredForm $form, string $locale): ?string
    {
        $pageId = (int) $form->privacyPolicyPageId;

        if ($pageId <= 0 || !$this->pages->isReachable($pageId, $locale)) {
            return null;
        }

        return $this->urls->url($pageId, $locale);
    }
}

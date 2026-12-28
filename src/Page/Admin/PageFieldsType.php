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

namespace OpenStudio\CmsBundle\Page\Admin;

use OpenStudio\CmsBundle\Page\Field\FieldDefinition;
use OpenStudio\CmsBundle\Page\Field\FieldDefinitions;
use OpenStudio\CmsBundle\Page\Field\FieldKind;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The values a page holds for the fields of its type, one widget per field, named by its code: a tab of the settings
 * of the page, and a panel of its content screen.
 */
final class PageFieldsType extends AbstractType
{
    /**
     * Optional: the form is also built without a container, and only the help of the fields reads it.
     */
    public function __construct(
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach ($options['definitions'] as $field) {
            [$type, $widget] = $this->widgetOf($field);

            $builder->add($field->code, $type, [
                'label' => $field->label($options['locale']),
                // Required to publish, not to save: a draft is written in
                // several sittings, and the writer refuses the publication.
                'required' => false,
                'help' => $this->helpOf($field),
                ...$widget,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'label' => false,
                'required' => false,
                'translation_domain' => 'openstudio_cms',
                'definitions' => FieldDefinitions::none(),
                'locale' => 'en_US',
            ])
            ->setAllowedTypes('definitions', FieldDefinitions::class)
            ->setAllowedTypes('locale', 'string');
    }

    /**
     * @return array{0: class-string, 1: array<string, mixed>}
     */
    private function widgetOf(FieldDefinition $field): array
    {
        return match ($field->kind) {
            FieldKind::Integer, FieldKind::Duration => [IntegerType::class, ['attr' => array_filter(['min' => $field->min, 'max' => $field->max], static fn ($bound): bool => null !== $bound)]],
            FieldKind::Decimal => [NumberType::class, ['scale' => 6, 'html5' => true, 'attr' => ['step' => 'any']]],
            FieldKind::Text => [TextType::class, []],
            FieldKind::LongText => [TextareaType::class, ['attr' => ['rows' => 4]]],
            FieldKind::Boolean => [CheckboxType::class, ['required' => false]],
            FieldKind::Choice => [ChoiceType::class, ['choices' => array_combine($field->choices, $field->choices), 'placeholder' => '—', 'choice_translation_domain' => false]],
            FieldKind::Date => [DateType::class, ['widget' => 'single_text', 'input' => 'string']],
        };
    }

    private function helpOf(FieldDefinition $field): ?string
    {
        $notes = array_filter([
            match ($field->kind) {
                FieldKind::Duration => $this->translate('In minutes.'),
                FieldKind::Integer, FieldKind::Decimal => null === $field->unit ? null : $this->translate('In %unit%.', ['%unit%' => rtrim($field->unit, '.')]),
                default => null,
            },
            $field->translated ? $this->translate('Written for this language.') : null,
            $field->required ? $this->translate('Needed to publish the page.') : null,
        ]);

        return [] === $notes ? null : implode(' ', $notes);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function translate(string $message, array $parameters = []): string
    {
        return null === $this->translator ? strtr($message, $parameters) : $this->translator->trans($message, $parameters, 'openstudio_cms');
    }
}

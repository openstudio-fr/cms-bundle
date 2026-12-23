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

namespace OpenStudio\CmsBundle\Settings\Admin;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Page\PageTypeTargets;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Length;

/**
 * A page type as a template: its name and description in the language being
 * edited, and the brief every page of the type is written from. The fields
 * are edited one by one beside it.
 */
final class PageTypeEditType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Name',
                'required' => false,
                'constraints' => [new Length(max: 255)],
                'help' => 'What the type is called in the back office and above a list of its pages, in this language.',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['rows' => 2],
                'constraints' => [new Length(max: 2000)],
            ])
            ->add('briefText', TextareaType::class, [
                'label' => 'Brief of the pages of this type',
                'required' => false,
                'attr' => ['rows' => 6],
                'constraints' => [new Length(max: 20000)],
                'help' => 'What every page of this type is about. The generator reads it before the brief of the page; how the pages are written goes in the writing instructions.',
            ])
            ->add('briefTone', TextType::class, [
                'label' => 'Tone',
                'required' => false,
                'constraints' => [new Length(max: 200)],
            ])
            ->add('briefAudience', TextType::class, [
                'label' => 'Audience',
                'required' => false,
                'constraints' => [new Length(max: 200)],
            ])
            ->add('instructions', TextareaType::class, [
                'label' => 'Writing instructions',
                'required' => false,
                'attr' => ['rows' => 8, 'data-testid' => 'cms-page-type-instructions'],
                'constraints' => [new Length(max: 20000)],
                'help' => 'How every page of this template is written: tone, length, sections expected, mandatory mentions. In markdown. The generator applies them as rules to every page of the template; the brief says what the pages are about.',
            ]);

        if ([] === $options['item_types']) {
            return;
        }

        $builder->add('appliesTo', ChoiceType::class, [
            'label' => 'Applies to',
            'multiple' => true,
            'expanded' => true,
            'choices' => ['Pages' => PageTypeTargets::PAGE] + self::itemChoices($options['item_types']),
            'constraints' => [new Count(min: 1, minMessage: 'Tick at least one: a template that applies to nothing could not be used.')],
            'help' => 'Where the template is offered: on a new page, and on the content screen of the items of the shop. What follows it already keeps it.',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            // The types of items the template can be opened to; none, and the question is not asked.
            ->setDefaults(['translation_domain' => TranslationDomain::NAME, 'item_types' => []])
            ->setAllowedTypes('item_types', CatalogueItemType::class.'[]');
    }

    /**
     * @param list<CatalogueItemType> $types
     *
     * @return array<string, string>
     */
    private static function itemChoices(array $types): array
    {
        $choices = [];

        foreach ($types as $type) {
            $choices[match ($type) {
                CatalogueItemType::Product => 'Products',
                CatalogueItemType::Category => 'Categories',
                CatalogueItemType::Content => 'Contents',
                CatalogueItemType::Folder => 'Folders',
                CatalogueItemType::Dealer => 'Stores',
            }] = $type->value;
        }

        return $choices;
    }
}

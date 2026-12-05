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

namespace OpenStudio\CmsBundle\Menu\Admin;

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Menu\MenuAddress;
use OpenStudio\CmsBundle\Menu\MenuTargetType;
use OpenStudio\CmsBundle\Menu\MenuTree;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The messages of the form errors are translated here: the form theme
 * prints them as they are.
 *
 * The target is a number the record picker writes once the editor found it by
 * a few letters of its title: no list of the whole site is sent with the form.
 * Without the script, the number is typed.
 */
final class CmsMenuItemType extends AbstractType
{
    private const string PAGE_SOURCE = 'admin.cms.partials.sources.pages';

    /**
     * The picker source of each kind of the catalogue and the query it takes: the routes of the adapter that serves a shop.
     *
     * @var array<string, array{string, array<string, int>}>
     */
    private const array CATALOGUE_SOURCES = [
        'content' => ['admin.cms.partials.sources.contents', []],
        'folder' => ['admin.cms.partials.sources.folders.search', []],
        'category' => ['admin.cms.partials.sources.categories', ['offline' => 1]],
        'product' => ['admin.cms.partials.sources.products', ['offline' => 1]],
    ];

    public function __construct(
        private readonly MenuAddress $addresses,
        private readonly MenuTargetCheck $targets,
        private readonly UrlGeneratorInterface $urls,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $locale = $options['source_locale'];
        $stored = MenuTargetType::fromStorage($options['stored_type']);
        $pickers = [];

        // A kind of the catalogue is offered where its picker source exists: a route of another adapter is tested, never
        // assumed. An entry already stored with a kind the host does not offer keeps it (its number, with no picker).
        foreach (self::CATALOGUE_SOURCES as $value => [$source, $query]) {
            $pickers[$value] = $this->sourceAddress($source, $query, $locale);
        }

        $kinds = [MenuTargetType::Page->label() => MenuTargetType::Page->value];

        foreach (self::CATALOGUE_SOURCES as $value => $unused) {
            $kind = MenuTargetType::from($value);

            if (null !== $pickers[$value] || (null !== $options['stored_type'] && $stored === $kind)) {
                $kinds[$kind->label()] = $kind->value;
            }
        }

        $kinds[MenuTargetType::Url->label()] = MenuTargetType::Url->value;
        $kinds[MenuTargetType::None->label()] = MenuTargetType::None->value;

        $builder
            ->add('targetType', ChoiceType::class, [
                'label' => 'This entry points at',
                'choices' => $kinds,
                'attr' => ['data-cms-menu-target-select' => 'true'],
            ])
            ->add('pageId', IntegerType::class, $this->target(MenuTargetType::Page, 'Page', $this->sourceAddress(self::PAGE_SOURCE, [], $locale)));

        $labels = [MenuTargetType::Content->value => 'Content', MenuTargetType::Folder->value => 'Folder', MenuTargetType::Category->value => 'Category', MenuTargetType::Product->value => 'Product'];
        $fields = [MenuTargetType::Content->value => 'contentId', MenuTargetType::Folder->value => 'folderId', MenuTargetType::Category->value => 'categoryId', MenuTargetType::Product->value => 'productId'];

        foreach ($fields as $value => $field) {
            if (!\in_array($value, $kinds, true)) {
                continue;
            }

            $builder->add($field, IntegerType::class, $this->target(
                MenuTargetType::from($value),
                $labels[$value],
                $pickers[$value],
                MenuTargetType::Product->value === $value ? 'Choose in the list, or type a few letters of the title or the start of the reference to narrow it.' : 'Choose in the list, or type a few letters of the title to narrow it.',
            ));
        }

        $builder
            // Not a UrlType: a menu entry legitimately points at a path of the
            // site, at an anchor, or at a mailto: address.
            ->add('url', TextType::class, [
                'label' => 'Web address',
                'required' => true,
                'help' => 'A full address such as https://example.org, a path of this site such as /contact, or an anchor such as #prices.',
                'row_attr' => ['data-cms-menu-target-field' => MenuTargetType::Url->value],
            ])
            ->add('label', TextType::class, [
                'label' => 'Label',
                'required' => false,
                'help' => 'Leave empty to show the title of the target.',
                'constraints' => [new Length(max: 255)],
            ])
            ->add('parent', ChoiceType::class, [
                'label' => 'Nested under',
                'choices' => ['Top level' => MenuTree::ROOT] + $options['parent_choices'],
                'help' => 'A menu goes three levels deep at most.',
            ])
            ->add('openNewTab', CheckboxType::class, [
                'label' => 'Open in a new tab',
                'required' => false,
            ])
            ->add('visible', CheckboxType::class, [
                'label' => 'Visible on the site',
                'required' => false,
                'help' => 'Untick to keep the entry here without showing it, with the entries under it. Tick it again to bring it back.',
            ]);

        // The fields that do not apply to the chosen type are hidden, so they
        // cannot be validated one by one: what has to hold is the combination.
        $builder->addEventListener(FormEvents::POST_SUBMIT, $this->validateCombination(...));
    }

    /**
     * Only the field of the chosen kind of target shows from the first paint:
     * the script that switches them runs once the page is loaded, and would
     * show all six fields until then. Without the script, the screen shows
     * them all again (`<noscript>` of the template), as the type is then
     * changed with no field following it.
     */
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $chosen = (string) $view['targetType']->vars['value'];

        foreach ($view as $child) {
            $kind = $child->vars['row_attr']['data-cms-menu-target-field'] ?? null;

            if (null !== $kind) {
                $child->vars['row_attr']['hidden'] = $kind !== $chosen;
            }
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'translation_domain' => 'openstudio_cms',
                // "One of these four fields, depending on that select" is not
                // something HTML validation can express: it would block the
                // form on the three fields that do not apply. The server
                // decides which one is required, and says so per field.
                'attr' => ['novalidate' => 'novalidate'],
                'parent_choices' => [],
                // The language the entry is edited in: the targets are named
                // in it, as its label is written in it.
                'source_locale' => null,
                // The kind the entry is stored with, when it is edited: kept in the list even where the host does not offer it.
                'stored_type' => null,
            ])
            ->setAllowedTypes('parent_choices', 'array')
            ->setAllowedTypes('source_locale', ['null', 'string'])
            ->setAllowedTypes('stored_type', ['null', 'string']);
    }

    /**
     * The address of a picker source, null when the host serves no such route.
     *
     * @param array<string, int> $query
     */
    private function sourceAddress(string $source, array $query, ?string $locale): ?string
    {
        try {
            return $this->urls->generate($source, $query + array_filter(['locale' => $locale]));
        } catch (RouteNotFoundException) {
            return null;
        }
    }

    /**
     * The options of the field of one kind of target: a number the record
     * picker fills from the searched source, offline records included since a
     * menu may be prepared before its target goes online. Without a source the
     * field is a plain number, kept for an entry stored with a kind the host
     * does not offer.
     *
     * @return array<string, mixed>
     */
    private function target(MenuTargetType $type, string $label, ?string $source, string $help = 'Choose in the list, or type a few letters of the title to narrow it.'): array
    {
        return [
            'label' => $label,
            'required' => true,
            'help' => $help,
            'attr' => ['min' => 1] + (null === $source ? [] : [
                'data-cms-picker' => $source,
                'data-cms-picker-searchable' => '1',
            ]),
            'row_attr' => ['data-cms-menu-target-field' => $type->value],
        ];
    }

    private function validateCombination(FormEvent $event): void
    {
        $form = $event->getForm();
        $data = $event->getData();

        if (!\is_array($data)) {
            return;
        }

        $type = MenuTargetType::fromStorage($data['targetType'] ?? null);

        match ($type) {
            MenuTargetType::Page => $this->requireTarget($form, $type, 'pageId', $data, 'Choose the page this entry points at.'),
            MenuTargetType::Content => $this->requireTarget($form, $type, 'contentId', $data, 'Choose the content this entry points at.'),
            MenuTargetType::Folder => $this->requireTarget($form, $type, 'folderId', $data, 'Choose the folder this entry points at.'),
            MenuTargetType::Category => $this->requireTarget($form, $type, 'categoryId', $data, 'Choose the category this entry points at.'),
            MenuTargetType::Product => $this->requireTarget($form, $type, 'productId', $data, 'Choose the product this entry points at.'),
            MenuTargetType::Url => $this->checkAddress($form, $data),
            // A heading has nothing to link to, so its label is all it has.
            MenuTargetType::None => $this->requireField($form, 'label', $data, 'An entry with no link needs a label.'),
        };
    }

    /**
     * The field of the chosen kind holds a record that can be the target: a
     * number not typed, or typed wrong, is refused here rather than by the
     * select that used to list them all.
     *
     * @param array<string, mixed> $data
     */
    private function requireTarget(FormInterface $form, MenuTargetType $type, string $field, array $data, string $message): void
    {
        if (!$form->has($field) || $form->get($field)->getErrors()->count() > 0) {
            return;
        }

        $id = $data[$field] ?? null;

        if (null === $id) {
            $form->get($field)->addError(new FormError($this->translate($message)));

            return;
        }

        $refusal = $this->targets->refusal($type, (int) $id, $this->translator->getLocale());

        if (null !== $refusal) {
            $form->get($field)->addError(new FormError($this->translate($refusal)));
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function requireField(FormInterface $form, string $field, array $data, string $message): void
    {
        if ('' === trim((string) ($data[$field] ?? ''))) {
            $form->get($field)->addError(new FormError($this->translate($message)));
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function checkAddress(FormInterface $form, array $data): void
    {
        $address = trim((string) ($data['url'] ?? ''));

        if ('' === $address) {
            $form->get('url')->addError(new FormError($this->translate('Type the address this entry points at.')));

            return;
        }

        if (null === $this->addresses->normalize($address)) {
            $form->get('url')->addError(new FormError($this->translate('This address cannot be used. Start it with https://, with / for a page of this site, or with # for an anchor.')));
        }
    }

    private function translate(string $message): string
    {
        return $this->translator->trans($message, [], TranslationDomain::NAME);
    }
}

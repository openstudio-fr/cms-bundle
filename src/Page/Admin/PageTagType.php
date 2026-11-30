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

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Page\PageTagName;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The fields of a tag, used to add one and to edit one.
 *
 * The name is checked here, by the form, rather than by the validator component: a Symfony application that runs the
 * screen needs no package beyond the form component, and the messages are the module's own, in its domain.
 */
final class PageTagType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, [
            'label' => 'Name',
            'help' => 'Shown as it is on every page that carries it, in every language.',
        ]);

        $builder->get('name')->addEventListener(FormEvents::POST_SUBMIT, $this->checkTheName(...));

        $builder->add('color', PageTagColorType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => TranslationDomain::NAME]);
    }

    /** The field trims what it was given: a name of spaces only reads as nothing. */
    private function checkTheName(FormEvent $event): void
    {
        $name = trim((string) $event->getData());

        if ('' === $name) {
            $event->getForm()->addError(new FormError($this->translate('Give the tag a name.')));
        } elseif (mb_strlen($name) > PageTagName::MAX_LENGTH) {
            $event->getForm()->addError(new FormError($this->translator->trans('This name is too long: %count% characters at most.', ['%count%' => PageTagName::MAX_LENGTH], TranslationDomain::NAME)));
        }
    }

    private function translate(string $message): string
    {
        return $this->translator->trans($message, [], TranslationDomain::NAME);
    }
}

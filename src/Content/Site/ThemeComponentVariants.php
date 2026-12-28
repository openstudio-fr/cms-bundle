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

namespace OpenStudio\CmsBundle\Content\Site;

use OpenStudio\CmsBundle\Content\ImageFraming;
use OpenStudio\CmsBundle\Content\Prop;
use OpenStudio\CmsBundle\Content\PropLabel;
use OpenStudio\CmsBundle\Content\PropType;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSection;
use OpenStudio\CmsBundle\Locale\TranslatableText;

/**
 * A variant of a component of the theme: a component of the site that draws
 * it with `cms_component()` (ADR 16) and hands it every prop, so that it looks
 * like the original until a stylesheet or some markup is added around it.
 *
 * The props are copied when the variant is made: one the theme adds later does
 * not reach it. A component is refused whole when one of its props cannot be
 * carried as it is, required or not: a variant never draws less than its source.
 */
final readonly class ThemeComponentVariants
{
    public function __construct(
        private SitePropReader $props = new SitePropReader(),
    ) {
    }

    /**
     * Why the component can have no variant, null when it can: the props in
     * the way are named as the form of the component labels them.
     */
    public function refusal(ThemeComponentSection $source): ?TranslatableText
    {
        $kept = [];
        $refused = [];

        foreach (self::ownProps($source->schema()->props) as $prop) {
            $spec = self::spec($prop);

            // Its reader tells what a component of the site cannot hold (a JSON value, a list too long), save for a list of
            // plain texts, which it would take for a list of objects.
            if ($prop->scalarItems || !$this->reads([$spec])) {
                $refused[] = TranslatableText::of('"%s"', PropLabel::of($prop));
            } else {
                $kept[] = $spec;
            }
        }

        if ([] !== $refused) {
            return TranslatableText::of('This component cannot have a variant: a component of the site cannot hold %s.', TranslatableText::of(implode(', ', array_fill(0, \count($refused), '%s')), ...$refused));
        }

        return $this->reads($kept) ? null : TranslatableText::of('This component cannot have a variant: a component of the site has from 1 to 20 props.');
    }

    /**
     * The variant as it is made, before any change: to be validated like any
     * component of the site.
     *
     * @throws InvalidSiteComponentException when the component can have none
     */
    public function of(ThemeComponentSection $source, string $code, string $label): SiteComponent
    {
        if (null !== $refusal = $this->refusal($source)) {
            throw InvalidSiteComponentException::because([(string) $refusal]);
        }

        $props = self::ownProps($source->schema()->props);
        $names = array_map(static fn (Prop $prop): string => $prop->name, $props);

        return new SiteComponent(
            $code,
            $label,
            mb_substr(\sprintf('A variant of "%s". %s', $source->label(), $source->description()), 0, 500),
            array_map(self::spec(...), $props),
            array_intersect_key($source->sample(), array_flip($names)),
            \sprintf("{{ %s('%s', {%s}) }}", SiteTemplateRenderer::CALL, $source->name(), implode(', ', array_map(static fn (string $name): string => $name.': props.'.$name, $names))),
        );
    }

    /**
     * The props the theme declares, without the ones the module adds to frame
     * a picture: the variant is given its own, handed on with the picture.
     *
     * @param list<Prop> $props
     *
     * @return list<Prop>
     */
    private static function ownProps(array $props): array
    {
        return array_values(array_filter($props, static fn (Prop $prop): bool => !ImageFraming::isFraming($prop)));
    }

    /**
     * @param list<array<string, mixed>> $specs
     */
    private function reads(array $specs): bool
    {
        try {
            $this->props->read($specs);
        } catch (InvalidSiteComponentException) {
            return false;
        }

        return true;
    }

    /**
     * The prop in the JSON form SitePropReader reads.
     *
     * @return array<string, mixed>
     */
    private static function spec(Prop $prop): array
    {
        $spec = ['name' => $prop->name, 'type' => $prop->type->value, 'label' => $prop->label];
        $help = $prop->help ?? '';

        // The reader puts the kind of record back in front of the help.
        if (PropType::Reference === $prop->type && null !== $prop->record) {
            $help = str_starts_with($help, $prop->record.'.') ? substr($help, \strlen($prop->record) + 1) : $help;
        }

        if ('' !== trim($help)) {
            $spec['help'] = trim($help);
        }

        if ($prop->required) {
            $spec['required'] = true;
        }

        return $spec + match ($prop->type) {
            PropType::Text => ['max' => $prop->max ?? 255, 'default' => (string) $prop->default],
            PropType::Html, PropType::Url => ['default' => (string) $prop->default],
            PropType::Integer => ['min' => $prop->min, 'max' => $prop->max, 'default' => $prop->default],
            PropType::Boolean => ['default' => true === $prop->default],
            PropType::Choice => ['choices' => $prop->choices, 'default' => (string) $prop->default],
            PropType::Reference => ['record' => $prop->record],
            PropType::Items => ['min' => $prop->minItems ?? 0, 'max' => $prop->maxItems ?? 12, 'items' => array_map(self::spec(...), self::ownProps($prop->items))],
            default => [],
        };
    }
}

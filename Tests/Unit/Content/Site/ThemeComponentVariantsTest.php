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

namespace OpenStudio\CmsBundle\Tests\Unit\Content\Site;

use OpenStudio\CmsBundle\Content\ImageFraming;
use OpenStudio\CmsBundle\Content\Prop;
use OpenStudio\CmsBundle\Content\PropSchema;
use OpenStudio\CmsBundle\Content\SectionDefinitionInterface;
use OpenStudio\CmsBundle\Content\Site\InvalidSiteComponentException;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\SiteComponentValidator;
use OpenStudio\CmsBundle\Content\Site\SitePropReader;
use OpenStudio\CmsBundle\Content\Site\SiteTemplateRenderer;
use OpenStudio\CmsBundle\Content\Site\ThemeComponentVariants;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSection;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Tests\Support\InMemoryDrawableSections;
use OpenStudio\CmsBundle\Tests\Support\InMemorySiteComponents;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;
use Symfony\UX\TwigComponent\ComponentRendererInterface;
use Twig\Error\RuntimeError;

/**
 * A variant of a component of the theme: a component of the site that draws it
 * with every prop it has.
 */
final class ThemeComponentVariantsTest extends TestCase
{
    public function testTheVariantHandsEveryPropToTheComponentItComesFrom(): void
    {
        $variant = (new ThemeComponentVariants())->of($this->component([Prop::text('average', 'average', required: true, max: 500), Prop::text('max_score', 'max_score', '5')]), 'RatingDark', 'Dark rating');

        self::assertSame('RatingDark', $variant->code);
        self::assertSame('Dark rating', $variant->label);
        self::assertSame("{{ cms_component('Molecules:Rating:Base', {average: props.average, max_score: props.max_score}) }}", $variant->template);
        self::assertSame('', $variant->css);
        self::assertNull($variant->provenance, 'No model wrote it.');
        self::assertSame(['average' => 'Average', 'max_score' => '5'], $variant->sample, 'The example of the theme.');
        self::assertStringStartsWith('A variant of "Rating Base". ', $variant->description);
        self::assertSame([], (new SiteTemplateRenderer())->problems($variant->template));
    }

    /**
     * Read back by the reader of the site, each prop is the one of the theme:
     * type, bounds, default, choices, kind of record, rows, help.
     */
    #[DataProvider('props')]
    public function testAPropIsCarriedAsItIs(Prop $prop): void
    {
        $variant = (new ThemeComponentVariants())->of($this->component([$prop]), 'Copy', 'Copy');
        // As the row keeps it.
        $stored = json_decode(json_encode($variant->props, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);

        self::assertEquals([$prop], (new SitePropReader())->read($stored)->props);
    }

    /**
     * @return iterable<string, array{Prop}>
     */
    public static function props(): iterable
    {
        yield 'a required text' => [Prop::text('title', 'title', required: true, max: 500, help: 'The heading')];
        yield 'a text with a default' => [Prop::text('href', 'href', '#', max: 500)];
        yield 'markup' => [Prop::html('body', 'body', '<p>Hello</p>', true)];
        yield 'an address' => [Prop::url('link', 'link', '/contact')];
        yield 'an integer without bounds' => [Prop::integer('img_width', 'img_width', 300, \PHP_INT_MIN, \PHP_INT_MAX)];
        yield 'a boolean' => [Prop::boolean('centered', 'centered', true)];
        yield 'a choice' => [Prop::choice('title_tag', 'title_tag', ['h2' => 'Level 2', 'h3' => 'Level 3'], 'h3')];
        yield 'a picture' => [Prop::image('photo', 'photo', true, 'The photo')];
        yield 'a video' => [Prop::video('film', 'film')];
        yield 'an embedded video' => [Prop::embed('player', 'player')];
        yield 'an icon' => [Prop::icon('icon', 'icon')];
        yield 'a record' => [Prop::reference('category_id', 'category_id', 'category', false, 'The category shown', searchable: true)];
        yield 'an object, one row' => [Prop::items('button', 'button', [Prop::text('label', 'label', required: true)], 0, 1)];
        yield 'a list of records' => [Prop::items('product_ids', 'product_ids', [Prop::reference('id', 'id', 'product', searchable: true)], 0, 12, 'The products')];
        yield 'the longest list' => [Prop::items('steps', 'steps', [Prop::text('step', 'step')], 1, 24)];
    }

    #[DataProvider('refusals')]
    public function testAComponentWithAPropThatCannotBeCarriedHasNoVariantRequiredOrNot(Prop $prop, string $label): void
    {
        $variants = new ThemeComponentVariants();
        $source = $this->component([Prop::text('title', 'title'), $prop]);

        self::assertSame(\sprintf('This component cannot have a variant: a component of the site cannot hold "%s".', $label), (string) $variants->refusal($source));

        $this->expectException(InvalidSiteComponentException::class);
        $variants->of($source, 'Copy', 'Copy');
    }

    /**
     * @return iterable<string, array{Prop, string}>
     */
    public static function refusals(): iterable
    {
        yield 'a JSON value' => [Prop::json('breadcrumb', 'breadcrumb'), 'Breadcrumb'];
        yield 'a list of plain texts' => [Prop::items('steps', 'steps', [Prop::text('value', 'value')], 0, 6, null, true), 'Steps'];
        yield 'a list that may hold more than 24 rows' => [Prop::items('ingredients', 'ingredients', [Prop::text('name', 'name')], 0, 50), 'Ingredients'];
        yield 'a choice that is not in lowercase' => [Prop::choice('size', 'Size of the card', ['XL' => 'XL'], 'XL'), 'Size of the card'];
        yield 'a row with such a choice' => [Prop::items('cards', 'cards', [Prop::choice('size', 'size', ['XL' => 'XL'], 'XL')]), 'Cards'];
    }

    public function testEveryPropThatPreventsTheVariantIsNamed(): void
    {
        $refusal = (new ThemeComponentVariants())->refusal($this->component([Prop::json('breadcrumb', 'breadcrumb'), Prop::text('title', 'title'), Prop::json('links', 'links')]));

        self::assertStringEndsWith('cannot hold "Breadcrumb", "Links".', (string) $refusal);
        self::assertSame('Ce composant ne peut pas avoir de variante : un composant du site ne peut pas contenir « Fil d’Ariane », « Liens ».', $refusal?->trans(self::french()));
    }

    public function testAComponentWithoutAPropOrWithTooManyHasNoVariant(): void
    {
        $variants = new ThemeComponentVariants();

        self::assertStringEndsWith('from 1 to 20 props.', (string) $variants->refusal($this->component([])));
        self::assertNull($variants->refusal($this->component(self::texts(20))));
        self::assertStringEndsWith('from 1 to 20 props.', (string) $variants->refusal($this->component(self::texts(21))));
    }

    public function testTheFramingTheModuleAddsToAPictureIsNoPropOfTheVariant(): void
    {
        $source = $this->component((new ImageFraming())->extend([Prop::image('photo', 'photo'), Prop::items('rows', 'rows', [Prop::image('picture', 'picture')])]));
        $variant = (new ThemeComponentVariants())->of($source, 'Copy', 'Copy');

        self::assertNull((new ThemeComponentVariants())->refusal($source));
        self::assertSame(['photo', 'rows'], array_column($variant->props, 'name'));
        self::assertSame(['picture'], array_column($variant->props[1]['items'], 'name'));
        self::assertSame(['photo', 'rows'], array_keys($variant->sample));
        self::assertStringEndsWith('{photo: props.photo, rows: props.rows}) }}', $variant->template);
    }

    /**
     * A card of a product the shop does not have draws nothing, or fails: no
     * reason to refuse its variant. A sample that leaves a drawable component
     * empty is refused as before.
     */
    public function testAVariantIsKeptWhereTheComponentOfTheThemeItselfDrawsNothingInThisShop(): void
    {
        $empty = $this->createStub(ComponentRendererInterface::class);
        $empty->method('createAndRender')->willReturn(" \n");
        $failing = $this->createStub(ComponentRendererInterface::class);
        $failing->method('createAndRender')->willThrowException(new RuntimeError('Impossible to access an attribute on a null variable.'));
        // Draws its average, and nothing without one.
        $drawing = $this->createStub(ComponentRendererInterface::class);
        $drawing->method('createAndRender')->willReturnCallback(static fn (string $name, array $props): string => '' !== ($props['average'] ?? '') ? '<p>'.$props['average'].'</p>' : '');

        foreach ([$empty, $failing, $drawing] as $renderer) {
            $source = $this->component([Prop::text('average', 'average', required: true)], $renderer);
            self::assertSame('Copy', $this->validator($source)->validate((new ThemeComponentVariants())->of($source, 'Copy', 'Copy'))->code);
        }

        $this->expectException(InvalidSiteComponentException::class);
        $this->expectExceptionMessage('The sample draws nothing');
        $source = $this->component([Prop::text('average', 'average', '4')], $drawing);
        $this->validator($source)->validate(new SiteComponent('Copy', 'Copy', 'A rating.', [['name' => 'average', 'type' => 'text', 'label' => 'Average']], [], "{% if props.average %}{{ cms_component('Molecules:Rating:Base', {average: props.average}) }}{% endif %}"));
    }

    private function validator(ThemeComponentSection $source): SiteComponentValidator
    {
        $sections = new InMemoryDrawableSections(others: [$source]);

        return new SiteComponentValidator(renderer: new SiteTemplateRenderer(sections: $sections), components: new InMemorySiteComponents([]), sections: $sections);
    }

    /**
     * What the editor keeps of a picture reaches the component drawn inside,
     * whatever name the caller gives the picture.
     */
    public function testAPictureHandedOnKeepsItsFraming(): void
    {
        $schema = new PropSchema((new ImageFraming())->extend([Prop::image('photo', 'photo')]));
        $section = new class($schema) implements SectionDefinitionInterface {
            /** @var array<string, mixed> */
            public array $given = [];

            public function __construct(private readonly PropSchema $schema)
            {
            }

            public function name(): string
            {
                return 'Molecules:Picture:Base';
            }

            public function label(): string
            {
                return 'Picture';
            }

            public function description(): string
            {
                return 'A picture.';
            }

            public function schema(): PropSchema
            {
                return $this->schema;
            }

            public function sample(): array
            {
                return [];
            }

            public function normalizeProps(array $props): array
            {
                return $this->schema->normalize($props);
            }

            public function render(array $props, string $locale): string
            {
                $this->given = $props;

                return '<img>';
            }
        };

        (new SiteTemplateRenderer(sections: new InMemoryDrawableSections(others: [$section])))->render(
            '{{ cms_component("Molecules:Picture:Base", {photo: props.cover}) }}',
            [],
            ['cover' => 12, 'cover__proportions' => '1:1', 'cover__focus_x' => 20, 'cover__focus_y' => 80, 'cover__zoom' => 150],
        );

        self::assertSame(['photo' => 12, 'photo__proportions' => '1:1', 'photo__focus_x' => 20, 'photo__focus_y' => 80, 'photo__zoom' => 150], $section->given);
    }

    /**
     * @return list<Prop>
     */
    private static function texts(int $count): array
    {
        return array_map(static fn (int $rank): Prop => Prop::text('text_'.$rank, 'text'), range(1, $count));
    }

    private static function french(): Translator
    {
        $translator = new Translator('fr_FR');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', require \dirname(__DIR__, 4).'/translations/openstudio_cms.fr_FR.php', 'fr_FR', TranslationDomain::NAME);

        return $translator;
    }

    /**
     * @param list<Prop> $props
     */
    private function component(array $props, ?ComponentRendererInterface $renderer = null): ThemeComponentSection
    {
        return new ThemeComponentSection('Molecules:Rating:Base', '', new PropSchema($props), [], $renderer ?? $this->createStub(ComponentRendererInterface::class));
    }
}

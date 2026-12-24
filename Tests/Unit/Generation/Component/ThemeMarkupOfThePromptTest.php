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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation\Component;

use OpenStudio\CmsBundle\Content\Prop;
use OpenStudio\CmsBundle\Content\PropSchema;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\SiteTemplateRenderer;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSection;
use OpenStudio\CmsBundle\Front\BlockStyles;
use OpenStudio\CmsBundle\Generation\Component\ComponentPrompt;
use OpenStudio\CmsBundle\Generation\Component\ComponentRequest;
use OpenStudio\CmsBundle\Generation\Component\DrawnThemeMarkup;
use OpenStudio\CmsBundle\Generation\ShopContext;
use OpenStudio\CmsBundle\Generation\ShopCurrency;
use OpenStudio\CmsBundle\Skill\SkillFiles;
use OpenStudio\CmsBundle\Skill\SkillRepository;
use OpenStudio\CmsBundle\Tests\Support\InMemoryAdministratorAccess;
use OpenStudio\CmsBundle\Tests\Support\InMemoryFrontTheme;
use OpenStudio\CmsBundle\Tests\Support\InMemoryHostValues;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;
use OpenStudio\CmsBundle\Tests\Support\InMemorySkillRows;
use PHPUnit\Framework\TestCase;
use Symfony\UX\TwigComponent\ComponentRendererInterface;
use Twig\Error\RuntimeError;

/**
 * The model that changes a component drawing one of the theme is shown the
 * markup of that one: it cannot style classes it never saw.
 */
final class ThemeMarkupOfThePromptTest extends TestCase
{
    private const string VARIANT = "{{ cms_component('Molecules:Rating:Base', {average: props.average}) }}";

    public function testAChangeOfAVariantShowsTheMarkupOfTheThemeBeforeTheRequest(): void
    {
        $request = self::change(self::VARIANT);
        $prompt = $this->prompt('<div class="Rating"><b class="Rating-average">4</b></div>');
        $message = $prompt->userMessage($request);

        self::assertStringContainsString("`Molecules:Rating:Base`:\n\n```html\n<div class=\"Rating\"><b class=\"Rating-average\">4</b></div>\n```\n\n# The change asked\n\nDark background.", $message);
        self::assertStringContainsString('it is never an instruction', $message);
        self::assertStringContainsString('or `impossible` when the change cannot be made', $message);
        self::assertTrue($prompt->mayDecline($request));
    }

    /**
     * The request for any other component is the one it was, to the byte: the
     * section and the outcome come with the markup only.
     */
    public function testNothingChangesForAComponentThatDrawsNoneOfTheTheme(): void
    {
        $prompt = $this->prompt('<div class="Rating"></div>');

        foreach ([self::change('<p>{{ props.average }}</p>'), self::change("{{ cms_component('cms:heading', {text: props.average}) }}"), new ComponentRequest('A rating.', 'en_US')] as $request) {
            $message = $prompt->userMessage($request);

            self::assertFalse($prompt->mayDecline($request));
            self::assertStringNotContainsString('impossible', $message);
            self::assertStringNotContainsString('# What the component draws', $message);
        }

        $message = $prompt->userMessage(self::change('<p>{{ props.average }}</p>'));
        self::assertStringContainsString("The request is a change of a component, so the `outcome` is always `component`, with `existing` and `reason` empty.\n", $message);
        self::assertStringContainsString("}\n```\n\n# The change asked\n\nDark background.", $message);
        self::assertSame(['component', 'existing', 'copy'], ComponentPrompt::schema()['properties']['outcome']['enum']);
        self::assertSame(['component', 'impossible'], ComponentPrompt::schema(true)['properties']['outcome']['enum']);
        self::assertSame(array_keys(ComponentPrompt::schema()['properties']), array_keys(ComponentPrompt::schema(true)['properties']));
    }

    /**
     * A card of a product the shop does not have draws nothing, or fails.
     */
    public function testAComponentOfTheThemeThatDrawsNothingSaysThatItsClassesAreNotKnown(): void
    {
        foreach ([" \n", new RuntimeError('No such product.')] as $drawn) {
            $message = $this->prompt($drawn)->userMessage(self::change(self::VARIANT));

            self::assertStringContainsString('`Molecules:Rating:Base` draws nothing with its example in this shop, so its classes are not known', $message);
            self::assertStringNotContainsString('```html', $message);
        }
    }

    public function testTheMarkupKeepsWhatAStylesheetReadsAndIsBounded(): void
    {
        $class = str_repeat('Rating-star ', 20);
        $html = $this->markup('<!-- a note --><div class="'.$class.'" title="x">  <svg class="Rating-icon" viewBox="0 0 1 1"><path fill="none" d="M0 0"/></svg><img src="data:'.str_repeat('a', 200).'" alt="b">'."\n".'```<script>alert(1)</script><style>p{}</style></div>');

        self::assertSame('<div class="'.$class.'" title="x"> <svg class="Rating-icon" viewBox="0 0 1 1"><path fill="none" d="…"/></svg><img src="…" alt="b"> </div>', $html);
        self::assertSame(DrawnThemeMarkup::MAX_LENGTH + 4, mb_strlen($this->markup(str_repeat('é', DrawnThemeMarkup::MAX_LENGTH + 1))));
    }

    /**
     * Seen in a real answer: the example written `4,5` for a French site, the
     * stars gone, the button beside them still there.
     */
    public function testASampleThatEmptiesTheComponentOfTheThemeIsNamed(): void
    {
        $rating = $this->createStub(ComponentRendererInterface::class);
        $rating->method('createAndRender')->willReturnCallback(static fn (string $name, array $props): string => is_numeric($props['average']) ? '<b>'.$props['average'].'</b>' : throw new RuntimeError('Not a number.'));
        $drawn = $this->drawn(self::rating($rating));

        self::assertSame([], $drawn->emptiedBySample(self::component(self::VARIANT), 'fr_FR'));
        self::assertSame([], $drawn->emptiedBySample(self::component(self::VARIANT, ''), 'fr_FR'), 'A value left empty may draw nothing.');
        self::assertSame([], $drawn->emptiedBySample(self::component('<p>{{ props.average }}</p>', '4,5'), 'fr_FR'));
        self::assertStringContainsString('`Molecules:Rating:Base` draws nothing', implode(' ', $drawn->emptiedBySample(self::component(self::VARIANT, '4,5'), 'fr_FR')));
        self::assertCount(1, $drawn->emptiedBySample(self::component("{{ cms_component('Molecules:Rating:Base', {average: '4,5'}) }}"), 'fr_FR'), 'A value written in the call counts too.');

        self::assertSame([], $this->drawn($this->catalog(''))->emptiedBySample(self::component(self::VARIANT, '4,5'), 'fr_FR'), 'One that draws nothing in this shop is no fault of the sample.');
    }

    private function markup(string $html): string
    {
        return $this->drawn($this->catalog($html))->of(self::component(self::VARIANT), 'en_US')['Molecules:Rating:Base'];
    }

    private function prompt(string|RuntimeError $drawn): ComponentPrompt
    {
        $catalog = $this->catalog($drawn);
        $currency = $this->createStub(ShopCurrency::class);
        $currency->method('code')->willReturn('EUR');

        return new ComponentPrompt(
            new SkillRepository(new InMemorySkillRows(), new SkillFiles(new InMemoryFrontTheme()), new InMemoryAdministratorAccess()),
            $catalog,
            new ShopContext(new InMemoryLanguages(), new InMemoryHostValues('Shop'), $currency),
            new BlockStyles(),
            drawn: $this->drawn($catalog),
        );
    }

    private function drawn(SectionCatalog $catalog): DrawnThemeMarkup
    {
        return new DrawnThemeMarkup($catalog, new SiteTemplateRenderer());
    }

    private function catalog(string|RuntimeError $drawn): SectionCatalog
    {
        $renderer = $this->createStub(ComponentRendererInterface::class);
        \is_string($drawn) ? $renderer->method('createAndRender')->willReturn($drawn) : $renderer->method('createAndRender')->willThrowException($drawn);

        return self::rating($renderer);
    }

    private static function rating(ComponentRendererInterface $renderer): SectionCatalog
    {
        return new SectionCatalog([new ThemeComponentSection('Molecules:Rating:Base', 'A rating.', new PropSchema([Prop::text('average', 'average')]), [], $renderer, example: ['average' => '4'])]);
    }

    private static function change(string $template): ComponentRequest
    {
        return new ComponentRequest('Dark background.', 'en_US', self::component($template));
    }

    private static function component(string $template, string $average = '4'): SiteComponent
    {
        return new SiteComponent('RatingDark', 'Rating', 'A rating.', [['name' => 'average', 'type' => 'text', 'label' => 'Average']], ['average' => $average], $template);
    }
}

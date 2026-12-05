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

namespace OpenStudio\CmsBundle\Tests\Unit\Showcase;

use OpenStudio\CmsBundle\Content\InvalidDocumentException;
use OpenStudio\CmsBundle\Content\Partial\PartialSection;
use OpenStudio\CmsBundle\Content\PropSchema;
use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Content\SectionAvailability;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\SectionDefinitionInterface;
use OpenStudio\CmsBundle\Content\SectionProviderInterface;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\SiteComponentSection;
use OpenStudio\CmsBundle\Content\Site\SiteTemplateRenderer;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSection;
use OpenStudio\CmsBundle\Showcase\CmsComponentGroup;
use OpenStudio\CmsBundle\Showcase\CmsComponentLibrary;
use OpenStudio\CmsBundle\Showcase\CmsExampleProvider;
use OpenStudio\UxShowcaseBundle\Library\ComponentLibraryInterface;
use OpenStudio\UxShowcaseBundle\Library\ComponentStatus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\UX\TwigComponent\ComponentRendererInterface;
use OpenStudio\CmsBundle\Tests\Support\InMemorySettingStore;
use OpenStudio\CmsBundle\Tests\Unit\Content\FakeSection;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;
use OpenStudio\CmsBundle\Tests\Support\Partial\FakePartial;

/**
 * The library of the component showcase over a catalogue of every origin: what is listed, under which status and group,
 * what is left out, and the one example of each component on offer.
 */
final class CmsComponentLibraryTest extends TestCase
{
    private SectionAvailability $availability;

    private CmsComponentLibrary $library;

    private CmsExampleProvider $examples;

    protected function setUp(): void
    {
        if (!interface_exists(ComponentLibraryInterface::class)) {
            self::markTestSkipped('The component showcase is not installed.');
        }

        $kept = new SiteComponentSection(PriceTable::component(), new PropSchema([]), new SiteTemplateRenderer());
        $prototype = PriceTable::component();
        $prototype = new SiteComponentSection(
            new SiteComponent('Timeline', 'Timeline', 'Steps.', $prototype->props, $prototype->sample, $prototype->template),
            new PropSchema([]),
            new SiteTemplateRenderer(),
            prototype: true,
        );
        $theme = new ThemeComponentSection('Layouts:CrossSelling:Base', '', new PropSchema([]), [], $this->createStub(ComponentRendererInterface::class));
        $partial = new PartialSection(new FakePartial('stores'), new IdentityTranslator());
        $provider = new class([$kept, $prototype, $theme, $partial, self::named('has space'), self::named('dotted.name'), self::named('Atoms:'.str_repeat('a', 120))]) implements SectionProviderInterface {
            /** @param list<SectionDefinitionInterface> $sections */
            public function __construct(private readonly array $sections)
            {
            }

            public function sections(): iterable
            {
                yield from $this->sections;
            }
        };

        $this->availability = new SectionAvailability(new InMemorySettingStore());
        $catalog = new SectionCatalog([new RichTextSection(), new FakeSection()], [$provider], $this->availability);
        $this->examples = new CmsExampleProvider($catalog);
        $this->library = new CmsComponentLibrary($catalog, $this->examples, new IdentityTranslator());
    }

    public function testTheLibraryIsNamedAfterTheCatalogueAndLeavesTheWrappingAndTheBarePageToTheShowcase(): void
    {
        self::assertSame('cms', $this->library->getName());
        self::assertSame('Pages and sections', $this->library->getLabel());
        self::assertNull($this->library->getWrapperTemplate());
        self::assertNull($this->library->getBareTemplate());
    }

    public function testEveryComponentTheShowcaseCanHoldIsListedUnderItsName(): void
    {
        self::assertSame(
            ['cms:richtext', 'Test:Fake', 'Site:PriceTable', 'Site:Timeline', 'Layouts:CrossSelling:Base', 'Partial:stores'],
            array_map(static fn ($reference) => $reference->name, $this->library->getComponents()),
            'A name the routes of the showcase refuse (a space, a dot, more than the 120 characters of the signed address) is left out, the others keep the order of the catalogue.',
        );
    }

    public function testThePrototypeAndWhatTheSitePutAwayAreHiddenAndTheRestIsReady(): void
    {
        $this->availability->setOffered('Test:Fake', false);

        $statuses = [];

        foreach ($this->library->getComponents() as $reference) {
            $statuses[$reference->name] = $reference->status;
        }

        self::assertSame(ComponentStatus::Hidden, $statuses['Site:Timeline'], 'A prototype is offered to nobody.');
        self::assertSame(ComponentStatus::Hidden, $statuses['Test:Fake'], 'A component put away in CMS > Components.');
        self::assertSame(ComponentStatus::Ready, $statuses['cms:richtext']);
        self::assertSame(ComponentStatus::Ready, $statuses['Site:PriceTable']);
        self::assertSame(ComponentStatus::Ready, $statuses['Layouts:CrossSelling:Base']);
        self::assertSame(ComponentStatus::Ready, $statuses['Partial:stores']);
    }

    public function testEachComponentIsGroupedByItsOriginAndTheGroupsAreDeclaredInDisplayOrder(): void
    {
        $groups = [];

        foreach ($this->library->getComponents() as $reference) {
            $groups[$reference->name] = $reference->group;
        }

        self::assertSame(CmsComponentGroup::Sections->value, $groups['cms:richtext']);
        self::assertSame(CmsComponentGroup::Sections->value, $groups['Test:Fake']);
        self::assertSame(CmsComponentGroup::Site->value, $groups['Site:PriceTable']);
        self::assertSame(CmsComponentGroup::Theme->value, $groups['Layouts:CrossSelling:Base']);
        self::assertSame(CmsComponentGroup::Partials->value, $groups['Partial:stores']);
        self::assertSame(['Sections of the module', 'Components of the theme', 'Components of the site', 'Partials'], $this->library->getGroups());
        self::assertEqualsCanonicalizing($this->library->getGroups(), array_values(array_unique($groups)));
    }

    public function testTheLabelOfAComponentIsTheOneTheScreensOfTheCmsGiveIt(): void
    {
        $labels = [];

        foreach ($this->library->getComponents() as $reference) {
            $labels[$reference->name] = $reference->label;
        }

        self::assertSame((new FakeSection())->label(), $labels['Test:Fake']);
        self::assertSame((new RichTextSection())->label(), $labels['cms:richtext']);
    }

    public function testOneFreeExampleIsGivenToEachComponentOnOfferAndToNoOther(): void
    {
        $this->availability->setOffered('Test:Fake', false);

        $examples = [];

        foreach ($this->library->getExampleProviders() as $provider) {
            foreach ($provider->getExamples() as $example) {
                $examples[$example->component][] = $example;
            }
        }

        self::assertSame(['cms:richtext', 'Site:PriceTable', 'Layouts:CrossSelling:Base', 'Partial:stores'], array_keys($examples), 'Not the prototype, not the component put away, not a name the showcase refuses.');

        foreach ($examples as $name => $forOne) {
            self::assertCount(1, $forOne, $name);
            self::assertSame(CmsExampleProvider::SLUG, $forOne[0]->slug);
            self::assertTrue($forOne[0]->isFree(), 'The showcase draws a component example with TwigComponent, which does not know a section of the CMS: a free example has no form to try values either.');
            self::assertStringContainsString("{{ cms_component_preview('".$name."') }}", (string) $forOne[0]->source);
        }
    }

    public function testTheFrameOfAnExampleFollowsTheHeightOfItsSectionAndFallsBackTo480Pixels(): void
    {
        $source = (string) iterator_to_array($this->examples->getExamples(), false)[0]->source;

        self::assertStringContainsString('height: 480px', $source, 'Until it is measured, and when it cannot be.');
        self::assertSame(1, preg_match('/ onload="([^"]+)"/', $source, $handler), 'The frame measures its content once loaded.');
        self::assertStringContainsString('this.style.height=this.contentDocument.documentElement.scrollHeight', $handler[1]);
        self::assertMatchesRegularExpression('/^try\{.+\}catch\(e\)\{\}$/', $handler[1], 'A document that cannot be read leaves the frame as it is.');
        self::assertSame(1, substr_count($source, '{{'), 'The handler holds no Twig of its own: the only expression is the address of the preview.');
        self::assertStringNotContainsString('{%', $source);
        self::assertStringNotContainsString('{#', $source);
    }

    public function testTheProviderIsTheLibrarysOwnAndNotAServiceTaggedForEveryLibrary(): void
    {
        self::assertSame([$this->examples], [...$this->library->getExampleProviders()]);
    }

    private static function named(string $name): SectionDefinitionInterface
    {
        return new class($name) implements SectionDefinitionInterface {
            public function __construct(private readonly string $name)
            {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function label(): string
            {
                return $this->name;
            }

            public function description(): string
            {
                return '';
            }

            public function schema(): PropSchema
            {
                return new PropSchema([]);
            }

            public function sample(): array
            {
                return [];
            }

            public function normalizeProps(array $props): array
            {
                throw InvalidDocumentException::because(['Never drawn.']);
            }

            public function render(array $props, string $locale): string
            {
                return '';
            }
        };
    }
}

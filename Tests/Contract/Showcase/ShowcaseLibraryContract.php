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

namespace OpenStudio\CmsBundle\Tests\Contract\Showcase;

use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Content\SectionAvailability;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Showcase\CmsComponentLibrary;
use OpenStudio\UxShowcaseBundle\Example\Example;
use OpenStudio\UxShowcaseBundle\Library\ComponentStatus;
use Twig\Environment;

/**
 * The library of the component showcase, at the level of the services of a host with the showcase installed (a host
 * does not have to serve its routes): what it lists, what it hides, how it groups, the one example of each component and
 * the frame that example draws, which is the signed preview of the bundle, requested through the whole kernel. Played by
 * Thelia (showcase 0.4) and by a Symfony application (showcase 0.5).
 */
trait ShowcaseLibraryContract
{
    abstract protected function cmsLibrary(): CmsComponentLibrary;

    abstract protected function sectionCatalog(): SectionCatalog;

    abstract protected function sectionAvailability(): SectionAvailability;

    abstract protected function twig(): Environment;

    /** @return array{status: int, body: string} */
    abstract protected function fetchFrame(string $address): array;

    public function testTheLibraryListsEveryComponentOfTheCatalogueUnderItsName(): void
    {
        $listed = array_map(static fn ($reference): string => $reference->name, $this->cmsLibrary()->getComponents());

        self::assertSame('cms', $this->cmsLibrary()->getName());
        self::assertContains(RichTextSection::NAME, $listed);
        self::assertSame(
            array_values(array_filter($this->sectionCatalog()->names(), CmsComponentLibrary::isListable(...))),
            $listed,
            'Every name of the catalogue the showcase can hold, in the order of the catalogue.',
        );
    }

    public function testAComponentPutAwayIsHiddenAndThePrototypesAreNotOffered(): void
    {
        $offered = $this->sectionCatalog()->offeredNames();
        $statuses = [];

        foreach ($this->cmsLibrary()->getComponents() as $reference) {
            $statuses[$reference->name] = $reference->status;
            self::assertSame(\in_array($reference->name, $offered, true) ? ComponentStatus::Ready : ComponentStatus::Hidden, $reference->status, $reference->name);
        }

        $away = $this->aComponentToPutAway();
        $before = $this->sectionAvailability()->disabled();

        try {
            self::assertSame(ComponentStatus::Ready, $statuses[$away], 'It is offered to start with.');
            $this->sectionAvailability()->setOffered($away, false);

            foreach ($this->cmsLibrary()->getComponents() as $reference) {
                if ($reference->name === $away) {
                    self::assertSame(ComponentStatus::Hidden, $reference->status, 'Put away in CMS > Components, hidden from the showcase.');
                }
            }

            foreach ($this->cmsLibrary()->getExampleProviders() as $provider) {
                foreach ($provider->getExamples() as $example) {
                    self::assertNotSame($away, $example->component, 'No example for a component put away.');
                }
            }
        } finally {
            foreach (array_diff($this->sectionAvailability()->disabled(), $before) as $name) {
                $this->sectionAvailability()->setOffered($name, true);
            }
        }
    }

    public function testEveryComponentIsInAGroupTheLibraryDeclares(): void
    {
        $groups = $this->cmsLibrary()->getGroups();

        self::assertNotSame([], $groups);

        foreach ($this->cmsLibrary()->getComponents() as $reference) {
            self::assertContains($reference->group, $groups, $reference->name);
        }
    }

    public function testEachComponentOnOfferHasOneExampleAndNoOtherHasAny(): void
    {
        $examples = [];

        foreach ($this->examples() as $example) {
            $examples[$example->component][] = $example;
        }

        $offered = array_values(array_filter($this->sectionCatalog()->offeredNames(), CmsComponentLibrary::isListable(...)));

        self::assertSame($offered, array_keys($examples));

        foreach ($examples as $name => $forOne) {
            self::assertCount(1, $forOne, $name);
            self::assertTrue($forOne[0]->isFree(), $name.': the showcase draws a component example with TwigComponent, which does not know a section of the CMS.');
        }
    }

    public function testTheFrameOfAnExampleIsTheSignedPreviewOfTheBundleAndItDrawsTheSection(): void
    {
        $example = $this->exampleOf(RichTextSection::NAME);

        $markup = $this->twig()->createTemplate((string) $example->source)->render();

        self::assertSame(1, preg_match('#<iframe src="(/cms-component-preview/section-cms:richtext/[^"]+)"#', $markup, $matches), 'The frame names the address of the preview: '.$markup);

        $answer = $this->fetchFrame(html_entity_decode($matches[1]));

        self::assertSame(200, $answer['status']);
        self::assertStringContainsString('class="cms-richtext"', $answer['body'], 'The section is drawn in the page of the theme.');
    }

    public function testTheAddressOfAFrameIsSignedForTheComponentItNames(): void
    {
        // Another component than the free text, whose frame the case above opens.
        $name = $this->aComponentToPutAway();
        $markup = $this->twig()->createTemplate((string) $this->exampleOf($name)->source)->render();

        self::assertSame(1, preg_match('#<iframe src="(/cms-component-preview/[^"]+)"#', $markup, $matches), 'The frame names the address of the preview: '.$markup);
        $address = html_entity_decode($matches[1]);
        self::assertStringContainsString('/section-'.$name.'/', rawurldecode($address), 'The frame of a component is the preview of that component.');
        self::assertSame(200, $this->fetchFrame($address)['status']);

        // Another component under the same signature: the preview refuses it.
        $forged = (string) preg_replace('#/section-[^/]+/#', '/section-'.RichTextSection::NAME.'/', $address, 1);

        self::assertNotSame($address, $forged);
        self::assertSame(404, $this->fetchFrame($forged)['status']);
    }

    /**
     * @return list<Example>
     */
    private function examples(): array
    {
        $examples = [];

        foreach ($this->cmsLibrary()->getExampleProviders() as $provider) {
            foreach ($provider->getExamples() as $example) {
                $examples[] = $example;
            }
        }

        return $examples;
    }

    private function exampleOf(string $component): Example
    {
        foreach ($this->examples() as $example) {
            if ($example->component === $component) {
                return $example;
            }
        }

        self::fail('No example for '.$component);
    }

    /**
     * A section the site may put away: any but the free text, which it may not.
     */
    private function aComponentToPutAway(): string
    {
        foreach ($this->sectionCatalog()->offeredNames() as $name) {
            if (CmsComponentLibrary::isListable($name) && $this->sectionAvailability()->canBeDisabled($name)) {
                return $name;
            }
        }

        self::fail('The catalogue offers no section that may be put away.');
    }
}
